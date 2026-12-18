<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;

/**
 * Authenticity, payload size, channel-to-tenant binding and duplicate event gate.
 *
 * The channel map (Meta phone_number_id / channel id => tenant id) MUST come from
 * trusted server-side configuration, never from the request.
 */
final class WebhookEventGate
{
    /** @param array<string,string> $channelTenants channel id => tenant id */
    public function __construct(
        private readonly ReplayStore $replayStore,
        private readonly int $maxBytes = 1048576,
        private readonly array $channelTenants = [],
    ) {
        if ($maxBytes < 1) {
            throw new InvalidArgumentException('maxBytes must be positive');
        }
        foreach ($channelTenants as $channel => $tenant) {
            if (!is_string($channel) || $channel === '' || !is_string($tenant) || $tenant === '') {
                throw new InvalidArgumentException('Invalid channel tenant map');
            }
        }
    }

    /**
     * True when the caller now owns processing of the event; false for a duplicate.
     * After handling, call markProcessed() (success) or release() (failure, allows retry).
     */
    public function accept(
        string $provider,
        string $connectionId,
        string $eventId,
        string $rawBody,
        ?string $signatureHeader,
        string $appSecret,
        string $expectedTenantId,
    ): bool {
        if (strlen($rawBody) > $this->maxBytes) {
            throw new InvalidArgumentException('Payload too large');
        }
        if (!MetaWebhookSignature::verify($rawBody, $signatureHeader, $appSecret)) {
            throw new InvalidArgumentException('Invalid webhook signature');
        }
        foreach ([$provider, $connectionId, $eventId, $expectedTenantId] as $value) {
            if ($value === '' || strlen($value) > 255) {
                throw new InvalidArgumentException('Invalid event identity');
            }
        }
        $boundTenant = $this->channelTenants[$connectionId] ?? null;
        if (!is_string($boundTenant) || !hash_equals($boundTenant, $expectedTenantId)) {
            throw new InvalidArgumentException('Channel not bound to tenant');
        }
        $this->assertPayloadChannels($rawBody, $connectionId);
        return $this->replayStore->reserve(self::eventKey($provider, $expectedTenantId, $connectionId, $eventId));
    }

    public function markProcessed(string $provider, string $tenantId, string $connectionId, string $eventId): void
    {
        $this->replayStore->markProcessed(self::eventKey($provider, $tenantId, $connectionId, $eventId));
    }

    public function release(string $provider, string $tenantId, string $connectionId, string $eventId): void
    {
        $this->replayStore->release(self::eventKey($provider, $tenantId, $connectionId, $eventId));
    }

    public static function eventKey(string $provider, string $tenantId, string $connectionId, string $eventId): string
    {
        return hash('sha256', json_encode([$provider, $tenantId, $connectionId, $eventId], JSON_THROW_ON_ERROR));
    }

    /**
     * Meta webhook GET verification handshake. Returns hub.challenge to echo
     * (as text/plain) or throws. Accepts PHP's mangled keys (hub_mode etc.).
     * @param array<string,mixed> $query
     */
    public static function verifySubscription(array $query, string $configuredVerifyToken): string
    {
        $get = static fn(string $name): mixed => $query['hub.' . $name] ?? $query['hub_' . $name] ?? null;
        $mode = $get('mode');
        $token = $get('verify_token');
        $challenge = $get('challenge');
        if ($configuredVerifyToken === '' || $mode !== 'subscribe' || !is_string($token)
            || !hash_equals($configuredVerifyToken, $token)) {
            throw new InvalidArgumentException('Webhook verification rejected');
        }
        if (!is_string($challenge) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $challenge)) {
            throw new InvalidArgumentException('Invalid webhook challenge');
        }
        return $challenge;
    }

    /** Every metadata.phone_number_id inside the signed payload must equal the bound channel. */
    private function assertPayloadChannels(string $rawBody, string $connectionId): void
    {
        try {
            $payload = json_decode($rawBody, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidArgumentException('Malformed webhook payload');
        }
        if (!is_array($payload)) {
            throw new InvalidArgumentException('Malformed webhook payload');
        }
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) (is_array($entry) ? ($entry['changes'] ?? []) : []) as $change) {
                $metadata = is_array($change) ? ($change['value']['metadata'] ?? null) : null;
                if (!is_array($metadata) || !array_key_exists('phone_number_id', $metadata)) {
                    continue;
                }
                $channel = $metadata['phone_number_id'];
                if ((!is_string($channel) && !is_int($channel)) || (string) $channel !== $connectionId) {
                    throw new InvalidArgumentException('Payload channel does not match connection');
                }
            }
        }
    }
}
