<?php
declare(strict_types=1);
/** Standalone synthetic fixture verification; no migrations or external calls. */
$fixture = json_decode(file_get_contents(__DIR__.'/../fixtures/test_accounts.json'), true, 512, JSON_THROW_ON_ERROR);
if (($fixture['classification'] ?? null) !== 'SYNTHETIC_TEST_DATA_ONLY') throw new RuntimeException('Refusing non-synthetic data');
if (($fixture['retention'] ?? null) !== 'KEEP_UNTIL_USER_EXPLICITLY_REQUESTS_DELETION') throw new RuntimeException('Retention contract missing');
$tenants = array_column($fixture['tenants'], null, 'id');
$actors = array_column($fixture['actors'], null, 'id');
$customers = array_column($fixture['customers'], null, 'id');
$conversations = array_column($fixture['conversations'], null, 'id');
$checks=0;
function verifyFixture(bool $pass, string $label): void {
    global $checks;
    if (!$pass) throw new RuntimeException('FAIL '.$label);
    $checks++;
    echo 'PASS '.$label.PHP_EOL;
}
verifyFixture(count($fixture['tenants'])===3, 'three synthetic companies retained');
verifyFixture(count($fixture['actors'])===5, 'five synthetic user profiles retained');
verifyFixture(count($fixture['customers'])===3, 'three synthetic customers retained');
verifyFixture(count($fixture['conversations'])===3, 'three synthetic conversations retained');
verifyFixture(count($tenants)===count($fixture['tenants']) && count($actors)===count($fixture['actors']), 'unique account identifiers');
foreach ($fixture['customers'] as $customer) verifyFixture(isset($tenants[$customer['tenant_id']]), 'customer references owned tenant');
foreach ($fixture['conversations'] as $conversation) {
    verifyFixture(isset($customers[$conversation['customer_id']]) && $customers[$conversation['customer_id']]['tenant_id']===$conversation['tenant_id'], 'conversation/customer tenant consistency');
}
foreach ($fixture['actors'] as $actor) verifyFixture(isset($tenants[$actor['tenant_id']]), 'actor references owned tenant');
function canRead(array $actor, array $conversation): bool {
    return ($actor['active'] ?? true) === true
        && $actor['tenant_id'] === $conversation['tenant_id']
        && in_array('conversation.read', $actor['permissions'], true);
}
verifyFixture(canRead($actors['demo-owner-a'], $conversations['demo-conversation-a']), 'owner A can read A');
verifyFixture(!canRead($actors['demo-owner-a'], $conversations['demo-conversation-b']), 'owner A cannot read B');
verifyFixture(!canRead($actors['demo-owner-b'], $conversations['demo-conversation-a']), 'owner B cannot read A');
verifyFixture(!canRead($actors['demo-owner-c'], $conversations['demo-conversation-b']), 'outside company cannot read store');
verifyFixture(!canRead($actors['demo-suspended-b'], $conversations['demo-conversation-b']), 'suspended account cannot read');
verifyFixture(!in_array('action.execute',$actors['demo-employee-a']['permissions'],true), 'employee cannot execute privileged actions');
verifyFixture($conversations['demo-conversation-b']['status']==='HUMAN_HANDLING', 'human-owned conversation flagged');
verifyFixture($fixture['retention']==='KEEP_UNTIL_USER_EXPLICITLY_REQUESTS_DELETION', 'retention commitment encoded');
echo 'TOTAL '.$checks.' TESTS PASSED'.PHP_EOL;
