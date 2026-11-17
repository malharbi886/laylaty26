<?php
declare(strict_types=1);
require __DIR__.'/../src/DemoLaylatyMerchantOnboarding.php';
use CustomerAI\SaaS\DemoLaylatyMerchantOnboarding;
$desk=new DemoLaylatyMerchantOnboarding(['admin-test']);
$count=0;
function verifySignup(bool $ok,string $message):void {global $count;if(!$ok)throw new RuntimeException('FAIL '.$message);$count++;echo 'PASS '.$message.PHP_EOL;}
function denySignup(callable $fn):bool{try{$fn();return false;}catch(DomainException|InvalidArgumentException $e){return true;}}
verifySignup(denySignup(fn()=>$desk->submitWithServices('app-one','owner-one','Demo One',[])),'missing service rejected before request creation');
verifySignup(denySignup(fn()=>$desk->submitWithServices('app-one','owner-one','Demo One',['LAYLATY_AI','LAYLATY_AI'])),'duplicate choice rejected before request creation');
verifySignup(denySignup(fn()=>$desk->submitWithServices('app-one','owner-one','Demo One',['MISSING'])),'unknown service rejected before request creation');
verifySignup(count($desk->listForAdmin('admin-test'))===0,'invalid registration creates no partial pending records');
$ap=$desk->submitWithServices('app-one','owner-one','Demo One',['LAYLATY_MARKETPLACE','LAYLATY_AI']);
verifySignup($ap['status']==='PENDING','complete registration pending');
verifySignup(count($ap['services'])===2,'services persisted together with request in demo');
verifySignup(denySignup(fn()=>$desk->activate('app-one','admin-test','LAYLATY_AI')),'service activation blocked before admin approval');
verifySignup($desk->listForAdmin('admin-test','PENDING')[0]['services']['LAYLATY_AI']==='SELECTED','admin sees checked services');
$desk->review('app-one','admin-test',true);
verifySignup($desk->serviceStatus('app-one','owner-one','LAYLATY_AI')==='SELECTED','approval not same as activation');
$desk->activate('app-one','admin-test','LAYLATY_AI');
verifySignup($desk->serviceStatus('app-one','owner-one','LAYLATY_AI')==='ACTIVE','only selected service activated');
verifySignup($desk->serviceStatus('app-one','owner-one','LAYLATY_MARKETPLACE')==='SELECTED','other selected service remains awaiting activation');
echo 'TOTAL '.$count.' passed'.PHP_EOL;
