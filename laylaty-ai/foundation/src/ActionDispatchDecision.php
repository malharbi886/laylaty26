<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use DomainException;

/**
 * Validates a pending external action against an immutable, trusted approval
 * and current conversation state. This is a preflight guard, not an executor.
 */
final class ActionDispatchDecision
{
    public static function authorize(
        TenantContext $context,
        TenantMembership $membership,
        string $requiredPermission,
        string $conversationStatus,
        ActionApproval $approval,
        string $actionId,
        string $actionType,
        string $canonicalPayloadHash,
        int $now
    ): void {
        $membership->authorize($context, $requiredPermission);
        // A human-owned conversation must not be operated on autonomously.
        if ($conversationStatus !== 'AI_HANDLING') {
            throw new DomainException('Conversation is not AI controlled');
        }
        ActionApprovalPolicy::requireApproved(
            $approval,
            $context->tenantId,
            $actionId,
            $actionType,
            $canonicalPayloadHash,
            $now
        );
    }
}
