<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;

/** Trusted immutable snapshot from server-side persistence, never agent output. */
final class ActionApproval
{
    public function __construct(
        public readonly string $approvalId,
        public readonly string $tenantId,
        public readonly string $actionId,
        public readonly string $actionType,
        public readonly string $payloadHash,
        public readonly string $requesterId,
        public readonly string $approverId,
        public readonly int $expiresAt,
        public readonly string $status,
        public readonly ?int $consumedAt = null,
    ) {
        foreach ([$approvalId, $tenantId, $actionId, $actionType, $requesterId, $approverId] as $value) {
            if ($value === '' || strlen($value) > 200) {
                throw new InvalidArgumentException('Invalid approval identifier');
            }
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
            throw new InvalidArgumentException('Invalid payload hash');
        }
        if (!in_array($status, ['PENDING', 'APPROVED', 'DENIED', 'REVOKED'], true)) {
            throw new InvalidArgumentException('Invalid approval status');
        }
        if ($expiresAt <= 0 || ($consumedAt !== null && $consumedAt < 0)) {
            throw new InvalidArgumentException('Invalid timestamps');
        }
    }
}
