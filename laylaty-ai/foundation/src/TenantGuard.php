<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use RuntimeException;
final class TenantGuard {
    /** Deny when a record's tenant does not exactly match the verified context. */
    public static function assertOwner(TenantContext $context, string $resourceTenantId): void {
        if (!hash_equals($context->tenantId, $resourceTenantId)) {
            throw new RuntimeException('Access denied');
        }
    }
}
