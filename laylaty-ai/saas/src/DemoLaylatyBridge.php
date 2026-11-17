<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

use DomainException;
use InvalidArgumentException;

/**
 * Pure mapper for SYNTHETIC Laylaty-style store data to the generic demo event.
 * Does not fetch Laylaty records, validate a real Laylaty signature or authorize a real store.
 */
final class DemoLaylatyBridge
{
    /**
     * The expected store ID must come from a trusted server-side connection binding,
     * NEVER from the same untrusted source as the incoming snapshot.
     */
    public static function mapProduct(string $expectedStoreId, array $snapshot): string
    {
        $storeId=$snapshot['store_id'] ?? null;
        $eventId=$snapshot['event_id'] ?? null;
        $sku=$snapshot['product_id'] ?? null;
        $title=$snapshot['title'] ?? null;
        $minor=$snapshot['price_halalas'] ?? null;
        $stock=$snapshot['available_units'] ?? null;
        $version=$snapshot['revision'] ?? null;
        if (!is_string($expectedStoreId) || !preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D',$expectedStoreId)
            || $storeId !== $expectedStoreId
            || !is_string($eventId) || !preg_match('/^[a-zA-Z0-9-]{8,100}$/D', $eventId)
            || !is_string($sku) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/D', $sku)
            || !is_string($title) || trim($title)==='' || strlen($title)>200
            || !is_int($minor) || $minor<0
            || !is_int($stock) || $stock<0
            || !is_int($version) || $version<1
            || ($snapshot['currency'] ?? null)!=='SAR') {
            throw new InvalidArgumentException('Invalid or cross-store synthetic Laylaty snapshot');
        }
        // Whitelist fields: do not leak customer data, secrets, or unapproved descriptions.
        return json_encode([
            'event_id'=>$eventId,
            'type'=>'product.upsert',
            'product'=>[
                'id'=>$sku,
                'name'=>$title,
                'price_minor'=>$minor,
                'currency'=>'SAR',
                'stock'=>$stock,
                'version'=>$version,
            ]
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
