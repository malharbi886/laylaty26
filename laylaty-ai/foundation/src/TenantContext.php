<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;
/** Immutable tenant identity resolved from a trusted authenticated server-side source. */
final class TenantContext {
    public function __construct(public readonly string $tenantId) {
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,127}$/D', $tenantId)) {
            throw new InvalidArgumentException('Invalid tenant identifier');
        }
    }
}
