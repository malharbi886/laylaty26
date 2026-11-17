<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;
use InvalidArgumentException;
use LaylatyAI\Security\ConversationStateMachine;

/** In-memory demo only: caller-supplied identities are NOT authentication. */
final class DemoConversationWorkspace
{
    private array $conversations = [];
    private array $subscriptions;

    /** @param array<int,array<string,mixed>> $conversations
     *  @param array<string,array<string,mixed>> $subscriptions trusted server-side demo snapshot
     */
    public function __construct(
        private readonly SaasTenantDirectory $directory,
        array $conversations,
        array $subscriptions
    ) {
        $this->subscriptions = $subscriptions;
        foreach ($conversations as $record) {
            $id = $record['id'] ?? null;
            $tenant = $record['tenant_id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $id)
                || isset($this->conversations[$id]) || !is_string($tenant) || $tenant === ''
                || !is_string($record['customer_id'] ?? null) || ($record['customer_id'] ?? '') === ''
                || !in_array($record['status'] ?? null,
                    ['NEW','AI_HANDLING','HUMAN_REQUIRED','HUMAN_HANDLING','RESOLVED','CLOSED'], true)
                || !is_array($record['messages'] ?? null) || $record['messages'] !== []) {
                throw new InvalidArgumentException('Invalid or duplicate demo conversation');
            }
            $record['messages'] = [];
            $this->conversations[$id] = $record;
        }
    }

    private function authorize(string $tenant, string $user, string $permission, string $feature, int $now): array
    {
        $principal = $this->directory->authorize($tenant, $user, $permission);
        $subscription = $this->subscriptions[$tenant] ?? [];
        SubscriptionEntitlement::requireFeature($principal, $subscription, $feature, $now);
        return $principal;
    }

    private function &ownedConversation(string $id, array $principal): array
    {
        if (!isset($this->conversations[$id])) throw new DomainException('Conversation unavailable');
        SaasTenantDirectory::assertResourceTenant($principal, $this->conversations[$id]['tenant_id']);
        return $this->conversations[$id];
    }

    public function listForTenant(string $tenant, string $user, int $now): array
    {
        $this->authorize($tenant, $user, 'conversation.read', 'conversation.read', $now);
        $result = [];
        foreach ($this->conversations as $conversation) {
            if ($conversation['tenant_id'] === $tenant) {
                $result[] = ['id'=>$conversation['id'], 'customer_id'=>$conversation['customer_id'],
                    'status'=>$conversation['status'], 'message_count'=>count($conversation['messages'])];
            }
        }
        return $result;
    }

    public function read(string $tenant, string $user, string $conversationId, int $now): array
    {
        $principal = $this->authorize($tenant, $user, 'conversation.read', 'conversation.read', $now);
        $conversation =& $this->ownedConversation($conversationId, $principal);
        return $conversation;
    }

    /** Response text comes from a server-owned verified source, never user-supplied. */
    public function agentReply(string $tenant, string $user, string $conversationId, callable $trustedResponse, int $now): array
    {
        $principal = $this->authorize($tenant, $user, 'ai.reply', 'ai.reply', $now);
        $conversation =& $this->ownedConversation($conversationId, $principal);
        ConversationStateMachine::requireAgentReply($conversation['status']);
        $response = $trustedResponse($tenant, $conversationId);
        if (!is_string($response) || trim($response) === '' || strlen($response) > 4000) {
            throw new DomainException('Verified response unavailable');
        }
        $message = ['speaker'=>'ai', 'text'=>$response, 'provenance'=>'TRUSTED_DEMO_SOURCE'];
        $conversation['messages'][] = $message;
        return $message;
    }

    public function requestHandoff(string $tenant, string $user, string $id, int $now): string
    {
        $principal = $this->authorize($tenant, $user, 'ai.reply', 'ai.reply', $now);
        $conversation =& $this->ownedConversation($id, $principal);
        $conversation['status'] = ConversationStateMachine::transition($conversation['status'], 'HUMAN_REQUIRED');
        return $conversation['status'];
    }

    public function acceptHandoff(string $tenant, string $user, string $id, int $now): string
    {
        $principal = $this->authorize($tenant, $user, 'conversation.write', 'conversation.read', $now);
        $conversation =& $this->ownedConversation($id, $principal);
        $conversation['status'] = ConversationStateMachine::transition($conversation['status'], 'HUMAN_HANDLING');
        return $conversation['status'];
    }

    public function humanReply(string $tenant, string $user, string $id, string $text, int $now): array
    {
        $principal = $this->authorize($tenant, $user, 'conversation.write', 'conversation.read', $now);
        $conversation =& $this->ownedConversation($id, $principal);
        if ($conversation['status'] !== 'HUMAN_HANDLING' || trim($text) === '' || strlen($text) > 4000) {
            throw new DomainException('Human message not allowed');
        }
        $message = ['speaker'=>'human', 'text'=>$text, 'author_id'=>$user];
        $conversation['messages'][] = $message;
        return $message;
    }
}
