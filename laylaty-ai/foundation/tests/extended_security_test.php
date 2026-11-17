<?php
declare(strict_types=1);
require __DIR__ . '/../src/TenantContext.php';
require __DIR__ . '/../src/MetaWebhookSignature.php';
require __DIR__ . '/../src/ReplayStore.php';
require __DIR__ . '/../src/WebhookEventGate.php';
require __DIR__ . '/../src/TenantMembership.php';
use LaylatyAI\Security\{TenantContext, ReplayStore, WebhookEventGate, TenantMembership};
$pass = 0;
function expect(bool $condition, string $test): void {
    global $pass;
    if (!$condition) { throw new RuntimeException("FAILED: $test"); }
    $pass++;
    echo "PASS $test\n";
}
function rejects(callable $task): bool {
    try { $task(); return false; }
    catch (InvalidArgumentException | RuntimeException $e) { return true; }
}
final class MemoryReplayStore implements ReplayStore {
    private array $seen = [];
    public function reserve(string $key): bool {
        if (isset($this->seen[$key])) return false;
        $this->seen[$key] = true;
        return true;
    }
}
$tenant = new TenantContext('tenant-1');
$member = new TenantMembership('user-1', 'tenant-1', ['conversation.read']);
$member->authorize($tenant, 'conversation.read');
expect(true, 'approved membership');
expect(rejects(fn() => $member->authorize(new TenantContext('tenant-2'), 'conversation.read')), 'cross-tenant denied');
expect(rejects(fn() => $member->authorize($tenant, 'billing.manage')), 'permission denied');
expect(rejects(fn() => (new TenantMembership('user-1', 'tenant-1', ['conversation.read'], false))->authorize($tenant,'conversation.read')), 'inactive denied');
$raw = '{"entry":[]}';
$secret = 'local-test-only';
$sig = 'sha256=' . hash_hmac('sha256', $raw, $secret);
$gate = new WebhookEventGate(new MemoryReplayStore(), 1024);
expect($gate->accept('meta', 'phone-1', 'event-1', $raw, $sig, $secret), 'first event accepted');
expect(!$gate->accept('meta', 'phone-1', 'event-1', $raw, $sig, $secret), 'duplicate denied');
expect($gate->accept('meta', 'phone-2', 'event-1', $raw, $sig, $secret), 'connection isolated');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-2', $raw, 'sha256=invalid', $secret)), 'forgery denied');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-2', str_repeat('x', 1025), $sig, $secret)), 'oversized denied');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', '', $raw, $sig, $secret)), 'missing id denied');
echo "TOTAL: $pass passed\n";
