<?php
declare(strict_types=1);
require __DIR__ . '/../src/AgentConfiguration.php';
require __DIR__ . '/../src/AgentExecutionPolicy.php';
use LaylatyAI\Agents\AgentConfiguration;
use LaylatyAI\Agents\AgentExecutionPolicy;
$counter = 0;
function ok(bool $value, string $description): void {
    global $counter;
    if (!$value) throw new RuntimeException('FAILED ' . $description);
    $counter++;
    echo 'PASS ' . $description . PHP_EOL;
}
function blocked(callable $run): bool {
    try { $run(); return false; }
    catch (DomainException | InvalidArgumentException $e) { return true; }
}
$cfg = new AgentConfiguration('tenant-a', 'agent-1', 1, 'مساعد المتجر', 'ar', 'PUBLISHED', ['catalog.search', 'booking.request']);
AgentExecutionPolicy::assertToolAllowed($cfg, 'tenant-a', 'catalog.search');
ok(true, 'read only search');
ok(blocked(fn() => AgentExecutionPolicy::assertToolAllowed($cfg, 'tenant-b', 'catalog.search')), 'cross tenant denied');
ok(blocked(fn() => AgentExecutionPolicy::assertToolAllowed($cfg, 'tenant-a', 'booking.request')), 'approval required');
AgentExecutionPolicy::assertToolAllowed($cfg, 'tenant-a', 'booking.request', true);
ok(true, 'approved booking request');
ok(blocked(fn() => AgentExecutionPolicy::assertToolAllowed($cfg, 'tenant-a', 'payment.refund', true)), 'unlisted dangerous tool denied');
ok(blocked(fn() => AgentExecutionPolicy::assertToolAllowed(new AgentConfiguration('tenant-a','agent-2',1,'Draft','en','DRAFT',['catalog.search']), 'tenant-a', 'catalog.search')), 'draft denied');
ok(blocked(fn() => new AgentConfiguration('bad/tenant','agent-3',1,'Test','ar','PUBLISHED',[])), 'identifier rejected');
ok(blocked(fn() => new AgentConfiguration('tenant-a','agent-3',0,'Test','ar','PUBLISHED',[])), 'invalid version rejected');
ok(blocked(fn() => new AgentConfiguration('tenant-a','agent-3',1,'Test','ar','PUBLISHED',['catalog.search','catalog.search'])), 'duplicate tool rejected');
ok(blocked(fn() => new AgentConfiguration('tenant-a','agent-3',1,'Test','ar','PUBLISHED',['../bad'])), 'invalid tool rejected');
echo "TOTAL $counter passed\n";
