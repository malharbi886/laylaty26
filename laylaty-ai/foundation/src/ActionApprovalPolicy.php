<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use DomainException;

/** Exact tenant, action, payload and expiry checks; does not consume the approval. */
final class ActionApprovalPolicy
{
    public static function requireApproved(
        ActionApproval $approval,
        string $tenantId,
        string $actionId,
        string $actionType,
        string $canonicalPayloadHash,
        int $now,
    ): void {
        if ($approval->status !== 'APPROVED' || $approval->consumedAt !== null
            || $now >= $approval->expiresAt || $now < 0
            || $approval->requesterId === $approval->approverId
            || $tenantId === '' || $actionId === '' || $actionType === ''
            || !hash_equals($approval->tenantId, $tenantId)
            || !hash_equals($approval->actionId, $actionId)
            || !hash_equals($approval->actionType, $actionType)
            || !hash_equals($approval->payloadHash, $canonicalPayloadHash)) {
            throw new DomainException('Action not approved');
        }
    }
}
