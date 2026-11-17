<?php
declare(strict_types=1);
namespace LaylatyAI\Security;
final class MetaWebhookSignature {
    /** HMAC-SHA256 of exact raw request bytes, using the Meta app secret. */
    public static function verify(string $rawBody, ?string $header, string $appSecret): bool {
        if ($appSecret === '' || $header === null || !preg_match('/^sha256=([a-fA-F0-9]{64})$/D', $header, $m)) {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $appSecret);
        return hash_equals($expected, strtolower($m[1]));
    }
}
