<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;

/**
 * Deterministic demonstration response from trusted, tenant-owned catalog data.
 * Does NOT perform LLM inference, live stock reservation, tax calculation or checkout.
 */
final class DemoProductAnswer
{
    public function __construct(private readonly DemoStoreConnector $connector)
    {
    }

    public function answer(
        string $tenantId,
        string $userId,
        string $connectionId,
        string $productId
    ): string {
        $p = $this->connector->verifiedProduct($tenantId, $userId, $connectionId, $productId);
        $amount = intdiv($p['price_minor'], 100);
        $fraction = $p['price_minor'] % 100;
        $price = number_format($amount, 0, '.', ',') . '.' . str_pad((string)$fraction, 2, '0', STR_PAD_LEFT);
        $availability = $p['stock'] > 0
            ? 'الكمية المسجلة في آخر تحديث: ' . $p['stock'] . '.'
            : 'المنتج غير متوفر وفق آخر تحديث للمخزون.';
        return 'بيانات تجريبية من المتجر: ' . $p['name']
            . '. السعر المسجل ' . $price . ' ريال سعودي. '
            . $availability
            . ' الأسعار والمخزون قد تتغير؛ لا يوجد طلب شراء أو دفع أو حجز مؤكد.';
    }
}
