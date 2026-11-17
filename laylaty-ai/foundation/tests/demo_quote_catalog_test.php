<?php
declare(strict_types=1);
require __DIR__ . '/../src/DemoQuoteCatalog.php';
use LaylatyAI\Demo\DemoQuoteCatalog;
$fixturePath = __DIR__ . '/../fixtures/all_store_conversations.json';
$catalog = new DemoQuoteCatalog($fixturePath);
$source = json_decode(file_get_contents($fixturePath), true, 512, JSON_THROW_ON_ERROR);
$count=0;
function demoCheck(bool $ok, string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException('FAILED '.$label);
    ++$count;
    echo 'PASS '.$label.PHP_EOL;
}
function demoReject(callable $task): bool {
    try { $task(); return false; }
    catch (DomainException | InvalidArgumentException $e) { return true; }
}
foreach ($source['scenarios'] as $scenario) {
    $quote = $catalog->quote($scenario['slug']);
    demoCheck($quote['total_sar'] === $scenario['quote']['total_sar'], 'exact fixture price '.$scenario['slug']);
    demoCheck(!$quote['booking_confirmed'] && !$quote['payment_received'], 'no false payment or booking '.$scenario['slug']);
    $response = $catalog->response($scenario['slug']);
    demoCheck(str_contains($response, number_format($quote['total_sar'])) && str_contains($response, 'وهمية'), 'clearly labeled response '.$scenario['slug']);
}
demoCheck(demoReject(fn()=> $catalog->quote('unknown-store')), 'unknown store rejected');
demoCheck(demoReject(fn()=> new DemoQuoteCatalog(__DIR__.'/missing.json')), 'missing fixture rejected');
$tmp = tempnam(sys_get_temp_dir(), 'laylaty-demo-');
if ($tmp === false) throw new RuntimeException('Cannot allocate test file');
try {
    $bad=$source;
    $bad['classification']='REAL_CUSTOMERS';
    file_put_contents($tmp, json_encode($bad, JSON_THROW_ON_ERROR));
    demoCheck(demoReject(fn()=>new DemoQuoteCatalog($tmp)), 'reject non-synthetic data');
    $bad=$source;
    $bad['scenarios'][0]['quote']['total_sar']++;
    file_put_contents($tmp, json_encode($bad, JSON_THROW_ON_ERROR));
    demoCheck(demoReject(fn()=>new DemoQuoteCatalog($tmp)), 'reject incorrect total');
    $bad=$source;
    $bad['scenarios'][0]['quote']['confirmed']=true;
    file_put_contents($tmp, json_encode($bad, JSON_THROW_ON_ERROR));
    demoCheck(demoReject(fn()=>new DemoQuoteCatalog($tmp)), 'reject fake confirmation');
} finally {
    unlink($tmp);
}
echo 'TOTAL '.$count.' passed'.PHP_EOL;
