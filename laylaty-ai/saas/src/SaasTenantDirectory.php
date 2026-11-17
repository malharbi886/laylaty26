<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;
use DomainException;
use InvalidArgumentException;

/** Framework-independent tenant directory. Production implementation must use persisted identity. */
final class SaasTenantDirectory
{
    private array $tenants = [];
    private array $memberships = [];

    /** @param array<int,array<string,mixed>> $tenants @param array<int,array<string,mixed>> $memberships */
    public function __construct(array $tenants, array $memberships)
    {
        foreach ($tenants as $tenant) {
            $id = $tenant['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $id)
                || isset($this->tenants[$id]) || !in_array($tenant['status'] ?? null, ['ACTIVE', 'SUSPENDED'], true)) {
                throw new InvalidArgumentException('Invalid or duplicate tenant');
            }
            $this->tenants[$id] = ['id'=>$id, 'name'=>(string)($tenant['name'] ?? ''), 'status'=>$tenant['status']];
        }
        foreach ($memberships as $membership) {
            $userId = $membership['user_id'] ?? null;
            $tenantId = $membership['tenant_id'] ?? null;
            $roles = $membership['permissions'] ?? null;
            if (!is_string($userId) || $userId === '' || !is_string($tenantId) || !isset($this->tenants[$tenantId])
                || !is_array($roles) || !array_is_list($roles) || !is_bool($membership['active'] ?? null)) {
                throw new InvalidArgumentException('Invalid membership');
            }
            foreach ($roles as $permission) {
                if (!is_string($permission) || !preg_match('/^[a-z][a-z.]{2,70}$/D', $permission)) {
                    throw new InvalidArgumentException('Invalid permission');
                }
            }
            $key = json_encode([$tenantId, $userId], JSON_THROW_ON_ERROR);
            if (isset($this->memberships[$key])) throw new InvalidArgumentException('Duplicate membership');
            $this->memberships[$key] = [
                'tenant_id'=>$tenantId, 'user_id'=>$userId,
                'permissions'=>$roles, 'active'=>$membership['active']
            ];
        }
    }

    /** Returns a tenant-scoped principal only after membership and tenant checks. */
    public function authorize(string $tenantId, string $userId, string $permission): array
    {
        $tenant = $this->tenants[$tenantId] ?? null;
        $membership = $this->memberships[json_encode([$tenantId, $userId], JSON_THROW_ON_ERROR)] ?? null;
        if ($tenant === null || $tenant['status'] !== 'ACTIVE' || $membership === null
            || !$membership['active'] || !in_array($permission, $membership['permissions'], true)) {
            throw new DomainException('Access denied');
        }
        return ['tenant_id'=>$tenantId,'user_id'=>$userId,'permission'=>$permission];
    }

    /** Only for records independently loaded via a tenant-filtered query. */
    public static function assertResourceTenant(array $principal, string $resourceTenantId): void
    {
        if (($principal['tenant_id'] ?? null) !== $resourceTenantId) {
            throw new DomainException('Cross-tenant resource denied');
        }
    }
}
