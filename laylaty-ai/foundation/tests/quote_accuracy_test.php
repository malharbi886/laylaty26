<?php
declare(strict_types=1);
require __DIR__.'/../src/QuoteAccuracyGuard.php';
use LaylatyAI\Security\QuoteAccuracyGuard;
$passed=0;
function assertQuote(bool $ok, string $label): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    $passed++;
    echo 'PASS '.$label.PHP_EOL;
}
function quoteRejected(callable $run): bool {
    try { $run(); return false; } catch (DomainException $e) { return true; }
}
$package=['id'=>'pkg-gold','max_guests'=>350,'total_sar'=>18500];
$request=['guests'=>300];
$quote=['package_id'=>'pkg-gold','guests'=>300,'extra_sar'=>2000,'total_sar'=>20500,
'source'=>'APPROVED_TEST_FIXTURE','availability'=>'SIMULATED_ONLY'];
QuoteAccuracyGuard::assertConsistent($package,$request,$quote);
assertQuote(true,'300 guest request within 350 guest max capacity');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,$request,[...$quote,'guests'=>350])),'do not substitute max capacity for requested guests');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,['guests'=>400],$quote)),'reject over-capacity request');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,$request,[...$quote,'total_sar'=>21500])),'reject wrong sum');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,$request,[...$quote,'package_id'=>'other'])),'reject wrong package');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,$request,[...$quote,'source'=>'AI_GUESSED'])),'reject guessed price');
assertQuote(quoteRejected(fn()=>QuoteAccuracyGuard::assertConsistent($package,$request,[...$quote,'availability'=>'CONFIRMED'])),'reject fabricated availability');
echo 'TOTAL '.$passed.' passed'.PHP_EOL;
