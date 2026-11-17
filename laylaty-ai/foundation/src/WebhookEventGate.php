<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
use InvalidArgumentException;

/** Authenticity, payload size and duplicate event gate. Channel-to-tenant mapping is separate. */
final class WebhookEventGate
{
    public function __construct(
        private readonly ReplayStore $replayStore,
        private readonly int $maxBytes = 1048576,
    ) {
        if ($maxBytes < 1) {
            throw new InvalidArgumentException('maxBytes must be positive');
        }
    }

    /** True for the first accepted event; false for duplicate event. */
    public function accept(
        string $provider,
        string $connectionId,
        string $eventId,
        string $rawBody,
        ?string $signatureHeader,
        string $appSecret,
    ): bool {
        if (strlen($rawBody) > $this->maxBytes) {
            throw new InvalidArgumentException('Payload too large');
        }
        if (!MetaWebhookSignature::verify($rawBody, $signatureHeader, $appSecret)) {
            throw new InvalidArgumentException('Invalid webhook signature');
        }
        foreach ([$provider, $connectionId, $eventId] as $value) {
            if ($value === '' || strlen($value) > 255) {
                throw new InvalidArgumentException('Invalid event identity');
            }
        }
        $identity = json_encode([$provider, $connectionId, $eventId], JSON_THROW_ON_ERROR);
        return $this->replayStore->reserve(hash('sha256', $identity));
    }
}
