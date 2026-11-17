<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;

/** Immutable outbound operation identity for a durable transactional outbox. */
final class OutboundOperation
{
    public function __construct(
        public readonly string $tenantId,
        public readonly string $operationId,
        public readonly string $actionType,
        public readonly string $payloadHash,
        public readonly string $idempotencyKey
    ) {
        foreach ([$tenantId, $operationId, $actionType, $idempotencyKey] as $value) {
            if ($value === '' || strlen($value) > 200) {
                throw new InvalidArgumentException('Invalid operation identity');
            }
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $payloadHash)) {
            throw new InvalidArgumentException('Invalid payload digest');
        }
    }

    public function dedupeKey(): string
    {
        // Length-prefix or encoding eliminates concatenation collisions.
        return hash('sha256', json_encode([
            $this->tenantId, $this->actionType, $this->idempotencyKey
        ], JSON_THROW_ON_ERROR));
    }
}
