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
        if (isset($this->seen[$key]) && $this->seen[$key] !== 'failed') return false;
        $this->seen[$key] = 'processing';
        return true;
    }
    public function markProcessed(string $key): void { if (($this->seen[$key] ?? null) === 'processing') $this->seen[$key] = 'processed'; }
    public function release(string $key): void { if (($this->seen[$key] ?? null) === 'processing') $this->seen[$key] = 'failed'; }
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
$gate = new WebhookEventGate(new MemoryReplayStore(), 1024, ['phone-1' => 'tenant-1', 'phone-2' => 'tenant-1', 'phone-9' => 'tenant-2']);
expect($gate->accept('meta', 'phone-1', 'event-1', $raw, $sig, $secret, 'tenant-1'), 'first event accepted');
expect(!$gate->accept('meta', 'phone-1', 'event-1', $raw, $sig, $secret, 'tenant-1'), 'in-flight duplicate denied');
$gate->markProcessed('meta', 'tenant-1', 'phone-1', 'event-1');
expect(!$gate->accept('meta', 'phone-1', 'event-1', $raw, $sig, $secret, 'tenant-1'), 'processed duplicate denied');
expect($gate->accept('meta', 'phone-2', 'event-1', $raw, $sig, $secret, 'tenant-1'), 'connection isolated');
expect($gate->accept('meta', 'phone-1', 'event-f', $raw, $sig, $secret, 'tenant-1'), 'event to fail accepted');
$gate->release('meta', 'tenant-1', 'phone-1', 'event-f');
expect($gate->accept('meta', 'phone-1', 'event-f', $raw, $sig, $secret, 'tenant-1'), 'failed event retry allowed');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-2', $raw, 'sha256=invalid', $secret, 'tenant-1')), 'forgery denied');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-2', str_repeat('x', 1025), $sig, $secret, 'tenant-1')), 'oversized denied');
expect(rejects(fn() => $gate->accept('meta', 'phone-1', '', $raw, $sig, $secret, 'tenant-1')), 'missing id denied');
// Channel -> tenant binding.
expect(rejects(fn() => $gate->accept('meta', 'phone-9', 'event-3', $raw, $sig, $secret, 'tenant-1')), 'channel of another tenant denied');
expect(rejects(fn() => $gate->accept('meta', 'phone-unknown', 'event-3', $raw, $sig, $secret, 'tenant-1')), 'unmapped channel denied');
expect(rejects(fn() => (new WebhookEventGate(new MemoryReplayStore()))->accept('meta', 'phone-1', 'event-3', $raw, $sig, $secret, 'tenant-1')), 'empty channel map fails closed');
$meta = fn(string $phone) => json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => $phone]]]]]]]);
$okBody = $meta('phone-1'); $okSig = 'sha256=' . hash_hmac('sha256', $okBody, $secret);
expect($gate->accept('meta', 'phone-1', 'event-4', $okBody, $okSig, $secret, 'tenant-1'), 'payload phone_number_id matches channel');
$badBody = $meta('phone-9'); $badSig = 'sha256=' . hash_hmac('sha256', $badBody, $secret);
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-5', $badBody, $badSig, $secret, 'tenant-1')), 'payload phone_number_id mismatch denied');
$junk = 'not json'; $junkSig = 'sha256=' . hash_hmac('sha256', $junk, $secret);
expect(rejects(fn() => $gate->accept('meta', 'phone-1', 'event-6', $junk, $junkSig, $secret, 'tenant-1')), 'malformed payload denied');
// Meta GET verification handshake.
$verify = 'local-verify-token-only';
expect(WebhookEventGate::verifySubscription(['hub_mode' => 'subscribe', 'hub_verify_token' => $verify, 'hub_challenge' => '1158201444'], $verify) === '1158201444', 'handshake returns challenge');
expect(WebhookEventGate::verifySubscription(['hub.mode' => 'subscribe', 'hub.verify_token' => $verify, 'hub.challenge' => 'abc'], $verify) === 'abc', 'handshake dotted keys');
expect(rejects(fn() => WebhookEventGate::verifySubscription(['hub_mode' => 'subscribe', 'hub_verify_token' => 'wrong', 'hub_challenge' => '1'], $verify)), 'handshake wrong token denied');
expect(rejects(fn() => WebhookEventGate::verifySubscription(['hub_mode' => 'unsubscribe', 'hub_verify_token' => $verify, 'hub_challenge' => '1'], $verify)), 'handshake wrong mode denied');
expect(rejects(fn() => WebhookEventGate::verifySubscription(['hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => '1'], '')), 'handshake unconfigured token denied');
expect(rejects(fn() => WebhookEventGate::verifySubscription(['hub_mode' => 'subscribe', 'hub_verify_token' => $verify, 'hub_challenge' => '<script>'], $verify)), 'handshake unsafe challenge denied');
echo "TOTAL: $pass passed\n";
