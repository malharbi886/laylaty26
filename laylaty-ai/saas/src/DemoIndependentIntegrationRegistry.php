<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;
use InvalidArgumentException;

/**
 * Independent SaaS integration directory. All records are SYNTHETIC and
 * in-memory; it does not connect to Laylaty's production database.
 *
 * A Laylaty store ID is an external identifier, NOT the SaaS tenant ID.
 * Real provisioning requires verified, authenticated store-owner consent
 * and a trusted Laylaty server-to-server approval assertion.
 */
final class DemoIndependentIntegrationRegistry
{
    private array $connections = [];
    private array $externalBindings = [];

    public function __construct(private readonly SaasTenantDirectory $directory)
    {
    }

    private static function validId(string $id): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $id)) {
            throw new InvalidArgumentException('Invalid ID');
        }
    }

    /**
     * Demo-only explicit approval flag stands in for a verified signed
     * statement from Laylaty; never take this boolean from an HTTP client.
     */
    public function provisionLaylaty(
        string $tenantId,
        string $ownerId,
        string $connectionId,
        string $laylatyStoreId,
        bool $trustedApproved,
        bool $merchantConsented
    ): array {
        $this->directory->authorize($tenantId, $ownerId, 'knowledge.manage');
        foreach ([$tenantId,$connectionId,$laylatyStoreId] as $id) self::validId($id);
        if (!$trustedApproved || !$merchantConsented) {
            throw new DomainException('Approval and consent both required');
        }
        if (isset($this->connections[$connectionId]) || isset($this->externalBindings['LAYLATY:'.$laylatyStoreId])) {
            throw new DomainException('Connection or external store already bound');
        }
        $record=[
            'connection_id'=>$connectionId,
            'tenant_id'=>$tenantId,
            'provider'=>'LAYLATY',
            'external_store_id'=>$laylatyStoreId,
            'status'=>'ACTIVE',
            'scopes'=>['catalog.read','stock.read','order_status.read'],
        ];
        $this->connections[$connectionId]=$record;
        $this->externalBindings['LAYLATY:'.$laylatyStoreId]=$connectionId;
        return $record;
    }

    public function resolve(string $tenantId,string $userId,string $connectionId): array
    {
        $this->directory->authorize($tenantId,$userId,'conversation.read');
        $record=$this->connections[$connectionId] ?? null;
        if ($record===null || $record['status']!=='ACTIVE' || $record['tenant_id']!==$tenantId) {
            throw new DomainException('Store connection unavailable');
        }
        return $record;
    }

    public function requireScope(
        string $tenantId,string $userId,string $connectionId,string $scope
    ): array {
        $record=$this->resolve($tenantId,$userId,$connectionId);
        if (!in_array($scope,$record['scopes'],true)) {
            throw new DomainException('Connector permission denied');
        }
        return $record;
    }

    public function revoke(string $tenantId,string $ownerId,string $connectionId): void
    {
        $this->directory->authorize($tenantId,$ownerId,'knowledge.manage');
        $record=$this->connections[$connectionId] ?? null;
        if ($record===null || $record['tenant_id']!==$tenantId || $record['status']!=='ACTIVE') {
            throw new DomainException('Store connection unavailable');
        }
        $this->connections[$connectionId]['status']='REVOKED';
        // Keep the external binding reserved: never allow silent transfer
        // across tenants without a secure ownership reconciliation.
    }

    public function listForTenant(string $tenantId,string $userId): array
    {
        $this->directory->authorize($tenantId,$userId,'conversation.read');
        $out=[];
        foreach ($this->connections as $record) {
            if ($record['tenant_id']===$tenantId) $out[]=$record;
        }
        return $out;
    }
}
