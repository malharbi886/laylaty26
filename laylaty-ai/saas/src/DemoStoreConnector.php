<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;
use InvalidArgumentException;

/**
 * Tenant-scoped store integration DEMO: signed generic webhook + approved catalog.
 * In-memory storage, not a production connector or a provider OAuth implementation.
 */
final class DemoStoreConnector
{
    private array $connections = [];
    private array $events = [];
    private array $catalog = [];

    public function __construct(private readonly SaasTenantDirectory $directory)
    {
    }

    /**
     * Secret must come from a secure server-side vault in production.
     * Connection IDs are globally unique; do not expose secrets to merchant browsers.
     */
    public function addConnection(
        string $tenantId,
        string $userId,
        string $connectionId,
        string $provider,
        string $webhookSecret,
        int $now
    ): void {
        $this->directory->authorize($tenantId, $userId, 'knowledge.manage');
        if (!preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $connectionId)
            || isset($this->connections[$connectionId])
            || !in_array($provider, ['generic', 'salla', 'zid', 'shopify', 'woocommerce'], true)
            || strlen($webhookSecret) < 32
            || $now < 0) {
            throw new InvalidArgumentException('Invalid connection');
        }
        // Non-generic adapters are reserved until official provider auth/webhooks exist.
        if ($provider !== 'generic') throw new DomainException('Provider adapter not implemented');
        $this->connections[$connectionId] = [
            'tenant_id'=>$tenantId, 'provider'=>$provider, 'secret'=>$webhookSecret, 'active'=>true
        ];
    }

    public function deactivate(string $tenantId, string $userId, string $connectionId): void
    {
        $this->directory->authorize($tenantId, $userId, 'knowledge.manage');
        $this->requireOwnedConnection($tenantId, $connectionId);
        $this->connections[$connectionId]['active']=false;
    }

    /** Derives tenant from *trusted connection registry*, never webhook payload. */
    public function receive(
        string $connectionId,
        string $rawBody,
        string $signature,
        int $timestamp,
        int $now
    ): string {
        $conn=$this->connections[$connectionId] ?? null;
        if ($conn === null || !$conn['active']) throw new DomainException('Connection unavailable');
        if (strlen($rawBody) > 65536 || $timestamp < 0 || abs($now-$timestamp) > 300
            || !preg_match('/^[a-f0-9]{64}$/D', $signature)) {
            throw new DomainException('Webhook rejected');
        }
        // Include timestamp in signature; prevents alteration of the replay window.
        $expected=hash_hmac('sha256', (string)$timestamp.'.'.$rawBody, $conn['secret']);
        if (!hash_equals($expected,$signature)) throw new DomainException('Signature invalid');
        $payload=json_decode($rawBody,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($payload)
            || !is_string($payload['event_id'] ?? null)
            || !preg_match('/^[a-zA-Z0-9-]{8,100}$/D', $payload['event_id'])
            || ($payload['type'] ?? null) !== 'product.upsert'
            || !is_array($payload['product'] ?? null)) {
            throw new DomainException('Invalid event');
        }
        // Event dedupe key includes connection, so two tenants can use same provider ID.
        $eventKey=$connectionId.':'.$payload['event_id'];
        if (isset($this->events[$eventKey])) return 'DUPLICATE';
        $p=$payload['product'];
        if (!is_string($p['id'] ?? null)
            || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $p['id'])
            || !is_string($p['name'] ?? null)
            || trim($p['name']) === '' || strlen($p['name']) > 200
            || !is_int($p['price_minor'] ?? null) || $p['price_minor'] < 0
            || ($p['currency'] ?? null) !== 'SAR'
            || !is_int($p['stock'] ?? null) || $p['stock'] < 0
            || !is_int($p['version'] ?? null) || $p['version'] < 1) {
            throw new DomainException('Invalid product');
        }
        $tenant=$conn['tenant_id'];
        $key=$connectionId.':'.$p['id'];
        $existing=$this->catalog[$tenant][$key] ?? null;
        // Ignore stale updates rather than reverting the visible price/stock.
        if ($existing !== null && $p['version'] <= $existing['version']) {
            $this->events[$eventKey]=true;
            return 'STALE';
        }
        $this->catalog[$tenant][$key]=[
            'connection_id'=>$connectionId,
            'product_id'=>$p['id'],
            'name'=>$p['name'],
            'price_minor'=>$p['price_minor'],
            'currency'=>'SAR',
            'stock'=>$p['stock'],
            'version'=>$p['version'],
            'source'=>'SIGNED_GENERIC_DEMO_WEBHOOK'
        ];
        $this->events[$eventKey]=true;
        return 'UPDATED';
    }

    public function catalog(string $tenantId, string $userId): array
    {
        $this->directory->authorize($tenantId, $userId, 'conversation.read');
        return array_values($this->catalog[$tenantId] ?? []);
    }

    public function verifiedProduct(
        string $tenantId, string $userId, string $connectionId, string $productId
    ): array {
        $this->directory->authorize($tenantId, $userId, 'conversation.read');
        $this->requireOwnedConnection($tenantId, $connectionId);
        $p=$this->catalog[$tenantId][$connectionId.':'.$productId] ?? null;
        if ($p === null) throw new DomainException('No approved product data');
        return $p;
    }

    private function requireOwnedConnection(string $tenantId, string $connectionId): void
    {
        $conn=$this->connections[$connectionId] ?? null;
        if ($conn === null || $conn['tenant_id'] !== $tenantId || !$conn['active']) {
            throw new DomainException('Connection unavailable');
        }
    }
}
