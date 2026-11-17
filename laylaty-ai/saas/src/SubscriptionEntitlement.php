<?php
declare(strict_types=1);
namespace CustomerAI\SaaS;
use DomainException;

/** Subscription checks. Store state in a trusted DB, not client-supplied fields. */
final class SubscriptionEntitlement
{
    /** @param array<string,mixed> $subscription */
    public static function requireFeature(array $principal, array $subscription, string $feature, int $now): void
    {
        if (!is_string($principal['tenant_id'] ?? null) || ($subscription['tenant_id'] ?? null) !== $principal['tenant_id']) {
            throw new DomainException('Invalid subscription tenant');
        }
        if (!in_array($feature, ['ai.reply', 'conversation.read', 'knowledge.manage', 'channels.whatsapp'], true)) {
            throw new DomainException('Feature unavailable');
        }
        $status = $subscription['status'] ?? null;
        $end = $subscription['access_until'] ?? null;
        $enabled = $subscription['features'] ?? null;
        if (!in_array($status, ['TRIAL', 'ACTIVE'], true) || !is_int($end) || $now >= $end
            || !is_array($enabled) || !in_array($feature, $enabled, true)) {
            throw new DomainException('Subscription inactive or feature disabled');
        }
    }

    /** Usage caps must be checked atomically when incrementing usage in production. */
    public static function requireAvailableQuota(int $used, int $limit): void
    {
        if ($used < 0 || $limit < 0 || $used >= $limit) {
            throw new DomainException('Quota unavailable');
        }
    }
}
