<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;

/**
 * DEMO ONLY. Joins authorization/entitlements to the persistent demo inbox.
 * $userId must originate from authenticated server session in a real app.
 * No HTTP API, session/authentication, billing, or live message delivery here.
 */
final class DemoAuthorizedInbox
{
    public function __construct(
        private readonly SaasTenantDirectory $directory,
        private readonly DemoPersistentInbox $inbox,
        private readonly array $subscriptions
    ) {}

    private function principal(string $tenantId, string $userId, string $permission, string $feature, int $now): array
    {
        $principal = $this->directory->authorize($tenantId, $userId, $permission);
        SubscriptionEntitlement::requireFeature(
            $principal,
            $this->subscriptions[$tenantId] ?? [],
            $feature,
            $now
        );
        return $principal;
    }

    public function list(string $tenantId, string $userId, int $now): array
    {
        $this->principal($tenantId, $userId, 'conversation.read', 'conversation.read', $now);
        return $this->inbox->listForTenant($tenantId);
    }

    public function read(string $tenantId, string $userId, string $conversationId, int $now): array
    {
        $this->principal($tenantId, $userId, 'conversation.read', 'conversation.read', $now);
        return $this->inbox->get($tenantId, $conversationId);
    }

    public function open(string $tenantId, string $userId, string $conversationId, string $customerId, int $now): void
    {
        $this->principal($tenantId, $userId, 'conversation.write', 'conversation.read', $now);
        $this->inbox->create($tenantId, $conversationId, $customerId);
    }

    public function changeStatus(string $tenantId, string $userId, string $conversationId, int $version, string $target, int $now): array
    {
        $required = $target === 'HUMAN_REQUIRED' ? 'ai.reply' : 'conversation.write';
        $feature = $target === 'HUMAN_REQUIRED' ? 'ai.reply' : 'conversation.read';
        $this->principal($tenantId, $userId, $required, $feature, $now);
        return $this->inbox->transition($tenantId, $conversationId, $version, $target);
    }

    /**
     * $trustedResponse must retrieve *tenant-approved* content, not user-supplied text.
     * Source provenance/content validation and send-time rechecks still needed in production.
     */
    public function aiReply(string $tenantId, string $userId, string $conversationId, int $version, callable $trustedResponse, int $now): array
    {
        $this->principal($tenantId, $userId, 'ai.reply', 'ai.reply', $now);
        $conversation = $this->inbox->get($tenantId, $conversationId);
        if ($conversation['version'] !== $version) throw new DomainException('Version conflict');
        \LaylatyAI\Security\ConversationStateMachine::requireAgentReply($conversation['status']);
        $reply = $trustedResponse($tenantId, $conversationId);
        if (!is_string($reply)) throw new DomainException('Invalid response source');
        // Append checks version + current AI ownership atomically under the demo file lock.
        return $this->inbox->appendAgentReply($tenantId, $conversationId, $version, $reply);
    }
}
