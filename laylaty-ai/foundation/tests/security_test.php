<?php
declare(strict_types=1);
require __DIR__ . '/../src/TenantContext.php';
require __DIR__ . '/../src/TenantGuard.php';
require __DIR__ . '/../src/MetaWebhookSignature.php';
use LaylatyAI\Security\MetaWebhookSignature;
use LaylatyAI\Security\TenantContext;
use LaylatyAI\Security\TenantGuard;
function check(bool $ok, string $name): void {
    if (!$ok) { throw new RuntimeException("FAILED: $name"); }
    echo "PASS $name\n";
}
$context = new TenantContext('tenant-A');
TenantGuard::assertOwner($context, 'tenant-A');
check(true, 'tenant owner permitted');
try {
    TenantGuard::assertOwner($context, 'tenant-B');
    check(false, 'tenant cross-access rejected');
} catch (RuntimeException $e) {
    check($e->getMessage() === 'Access denied', 'tenant cross-access rejected');
}
try {
    new TenantContext('../tenant');
    check(false, 'invalid tenant rejected');
} catch (InvalidArgumentException $e) {
    check(true, 'invalid tenant rejected');
}
$raw = '{"entry":[]}';
$sig = 'sha256=' . hash_hmac('sha256', $raw, 'test-secret');
check(MetaWebhookSignature::verify($raw, $sig, 'test-secret'), 'valid webhook signature');
check(!MetaWebhookSignature::verify($raw . ' ', $sig, 'test-secret'), 'modified body rejected');
check(!MetaWebhookSignature::verify($raw, $sig, 'bad-secret'), 'wrong secret rejected');
check(!MetaWebhookSignature::verify($raw, 'sha256=garbage', 'test-secret'), 'malformed header rejected');
check(!MetaWebhookSignature::verify($raw, null, 'test-secret'), 'missing header rejected');
check(!MetaWebhookSignature::verify($raw, $sig, ''), 'missing app secret rejected');
