<?php
declare(strict_types=1);
/** Non-destructive validation of fictional scenario files. */
$path=__DIR__.'/../fixtures/all_store_conversations.json';
$data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
if (($data['classification']??null)!=='SYNTHETIC_TEST_DATA_ONLY') throw new RuntimeException('Not synthetic');
if (($data['retention']??null)!=='KEEP_UNTIL_USER_EXPLICITLY_REQUESTS_DELETION') throw new RuntimeException('Do not remove fixtures');
$scenarios=$data['scenarios']??[];
if (count($scenarios)!==17) throw new RuntimeException('Expected 17 categories');
$ids=[];$categories=[];$tested=0;
foreach ($scenarios as $s) {
    $id=$s['scenario_id'];
    if(isset($ids[$id])) throw new RuntimeException('Duplicate scenario id');
    $ids[$id]=true;
    if(isset($categories[$s['category']])) throw new RuntimeException('Duplicate category');
    $categories[$s['category']]=true;
    $q=$s['quote'];
    foreach(['base_sar','extra_sar','total_sar'] as $k) {
        if(!is_int($q[$k])||$q[$k]<0) throw new RuntimeException('Invalid money value');
    }
    if($q['base_sar']+$q['extra_sar']!==$q['total_sar']) throw new RuntimeException('Invalid quote');
    if($q['currency']!=='SAR'||$q['source']!=='SYNTHETIC_FIXTURE_ONLY'||$q['paid']||$q['confirmed']) throw new RuntimeException('Unsafe synthetic quote');
    if(count($s['conversation'])!==6) throw new RuntimeException('Expected six messages');
    foreach($s['conversation'] as $i=>$m) {
        if(($m['speaker']??null)!==($i%2===0?'customer':'ai') || trim($m['text']??'')==='') throw new RuntimeException('Invalid dialogue');
    }
    foreach(['customer','business','agent'] as $entity) {
        if(empty($s[$entity]['name'])) throw new RuntimeException('Missing entity');
    }
    $tested++;
    echo 'PASS '.$s['scenario_id'].' '.$s['category'].PHP_EOL;
}
echo 'TOTAL '.$tested.' scenario checks passed; '.($tested*6).' messages validated'.PHP_EOL;
