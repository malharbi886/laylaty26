<?php
declare(strict_types=1);
namespace LaylatyAI\Demo;
use DomainException;
use InvalidArgumentException;
use JsonException;

/** Read-only synthetic quote catalog. Not a live booking, pricing or payment service. */
final class DemoQuoteCatalog
{
    private array $scenarios = [];

    public function __construct(string $fixturePath)
    {
        $json = @file_get_contents($fixturePath);
        if ($json === false) throw new InvalidArgumentException('Synthetic fixture unavailable');
        try {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('Invalid synthetic fixture JSON', 0, $e);
        }
        if (!is_array($document) || ($document['classification'] ?? null) !== 'SYNTHETIC_TEST_DATA_ONLY'
            || ($document['retention'] ?? null) !== 'KEEP_UNTIL_USER_EXPLICITLY_REQUESTS_DELETION'
            || !isset($document['scenarios']) || !is_array($document['scenarios'])) {
            throw new DomainException('Refusing unapproved or non-synthetic knowledge');
        }
        foreach ($document['scenarios'] as $item) {
            if (!is_array($item)) throw new DomainException('Malformed catalog record');
            $slug = $item['slug'] ?? null;
            $quote = $item['quote'] ?? null;
            if (!is_string($slug) || !preg_match('/^[a-z][a-z0-9-]{1,79}$/D', $slug)
                || isset($this->scenarios[$slug]) || !is_array($quote)
                || ($quote['source'] ?? null) !== 'SYNTHETIC_FIXTURE_ONLY'
                || ($quote['currency'] ?? null) !== 'SAR'
                || ($quote['paid'] ?? null) !== false || ($quote['confirmed'] ?? null) !== false
                || ($item['business']['is_fictional'] ?? null) !== true
                || ($item['customer']['is_fictional'] ?? null) !== true) {
                throw new DomainException('Invalid synthetic catalog entry');
            }
            foreach (['base_sar', 'extra_sar', 'total_sar'] as $field) {
                if (!isset($quote[$field]) || !is_int($quote[$field]) || $quote[$field] < 0) {
                    throw new DomainException('Invalid money field');
                }
            }
            if ($quote['base_sar'] > PHP_INT_MAX - $quote['extra_sar']
                || $quote['base_sar'] + $quote['extra_sar'] !== $quote['total_sar']) {
                throw new DomainException('Inconsistent price');
            }
            $this->scenarios[$slug] = $item;
        }
    }

    public function quote(string $slug): array
    {
        if (!isset($this->scenarios[$slug])) {
            throw new DomainException('No verified demo quote for this store');
        }
        $scenario = $this->scenarios[$slug];
        $price = $scenario['quote'];
        return [
            'scenario_id' => $scenario['scenario_id'],
            'store' => $scenario['business']['name'],
            'category' => $scenario['category'],
            'base_sar' => $price['base_sar'],
            'extra_sar' => $price['extra_sar'],
            'total_sar' => $price['total_sar'],
            'currency' => 'SAR',
            'source' => 'SYNTHETIC_FIXTURE_ONLY',
            'booking_confirmed' => false,
            'payment_received' => false,
        ];
    }

    public function response(string $slug): string
    {
        $q = $this->quote($slug);
        $n = static fn(int $value): string => number_format($value, 0, '.', ',');
        return 'هذه أسعار وهمية لأغراض الاختبار فقط في ' . $q['store'] . ': '
            . 'الخدمة الأساسية ' . $n($q['base_sar']) . ' ريال، '
            . 'والإضافة ' . $n($q['extra_sar']) . ' ريال، '
            . 'والإجمالي ' . $n($q['total_sar']) . ' ريال. '
            . 'لا يوجد دفع أو حجز مؤكد، ولا يمكن تأكيد التوفر من بيانات الاختبار.';
    }
}
