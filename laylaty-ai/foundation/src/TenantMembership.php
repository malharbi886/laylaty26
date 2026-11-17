<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;
use RuntimeException;

/** Membership must be loaded from trusted server-side storage after authentication. */
final class TenantMembership
{
    /** @param list<string> $permissions */
    public function __construct(
        public readonly string $userId,
        public readonly string $tenantId,
        private readonly array $permissions,
        public readonly bool $active = true,
    ) {
        if ($userId === '' || $tenantId === '') {
            throw new InvalidArgumentException('Missing membership identity');
        }
    }

    public function authorize(TenantContext $tenant, string $permission): void
    {
        if (!$this->active || !hash_equals($this->tenantId, $tenant->tenantId) ||
            $permission === '' || !in_array($permission, $this->permissions, true)) {
            throw new RuntimeException('Access denied');
        }
    }
}
