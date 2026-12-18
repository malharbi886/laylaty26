<?php
declare(strict_types=1);
require __DIR__ . '/../src/ReplayStore.php';
require __DIR__ . '/../src/PdoReplayStore.php';
use LaylatyAI\Security\PdoReplayStore;
$pass = 0;
function expect(bool $condition, string $test): void {
    global $pass;
    if (!$condition) { throw new RuntimeException("FAILED: $test"); }
    $pass++;
    echo "PASS $test\n";
}
// In-memory SQLite only; schema mirrors docs/04-REPLAY-STORAGE.md.
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE webhook_replay_keys (
    event_key CHAR(64) PRIMARY KEY,
    status VARCHAR(16) NOT NULL DEFAULT 'processing' CHECK (status IN ('processing','processed','failed')),
    lease_expires_at BIGINT NULL, attempts INT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at BIGINT NULL)");
$now = 1_000_000;
$store = new PdoReplayStore($pdo, 60, function () use (&$now): int { return $now; });
$status = fn(string $k) => $pdo->query("SELECT status FROM webhook_replay_keys WHERE event_key='$k'")->fetchColumn();
$a = hash('sha256', 'a'); $b = hash('sha256', 'b'); $c = hash('sha256', 'c');

expect($store->reserve($a), 'first reservation claims processing lease');
expect($status($a) === 'processing', 'status is processing');
expect(!$store->reserve($a), 'concurrent duplicate denied while lease valid');
$store->markProcessed($a);
expect($status($a) === 'processed', 'markProcessed sets processed');
$now += 1000;
expect(!$store->reserve($a), 'processed key never re-claimed');

expect($store->reserve($b), 'second event reserved');
$store->release($b);
expect($status($b) === 'failed', 'release marks failed');
expect($store->reserve($b), 'failed event can be retried');
$store->markFailed($b);
expect($store->reserve($b), 'markFailed alias allows retry');
expect((int) $pdo->query("SELECT attempts FROM webhook_replay_keys WHERE event_key='$b'")->fetchColumn() === 3, 'attempts counted');

expect($store->reserve($c), 'event reserved by crashed worker');
$now += 59;
expect(!$store->reserve($c), 'lease not yet expired is not re-claimed');
$now += 1;
expect($store->reserve($c), 'expired processing lease re-claimed');
expect(!$store->reserve($c), 'new lease blocks duplicates again');

$threw = false;
try { $store->reserve('not-a-key'); } catch (InvalidArgumentException) { $threw = true; }
expect($threw, 'invalid key rejected');
$threw = false;
try { new PdoReplayStore($pdo, 0); } catch (InvalidArgumentException) { $threw = true; }
expect($threw, 'invalid lease rejected');
echo "TOTAL: $pass passed\n";
