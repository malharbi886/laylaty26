<?php
declare(strict_types=1);
require __DIR__.'/../src/DemoLaylatyMerchantOnboarding.php';
require __DIR__.'/../src/DemoPersistentMerchantApplications.php';
use CustomerAI\SaaS\DemoPersistentMerchantApplications;

$count=0;
function resultCheck(bool $ok,string $name):void {
 global $count;
 if(!$ok)throw new RuntimeException('FAIL '.$name);
 $count++;echo 'PASS '.$name.PHP_EOL;
}
function mustDeny(callable $fn):bool {
 try{$fn();return false;}catch(DomainException|InvalidArgumentException $e){return true;}
}
$file=tempnam(sys_get_temp_dir(),'laylaty-join-');
if($file===false)throw new RuntimeException('Cannot allocate demo file');
try {
  $store=new DemoPersistentMerchantApplications($file,['admin-one','admin-two']);
  resultCheck(mustDeny(fn()=>$store->submit('app-one','merchant-one','Demo Store',[])),'empty service choice refused');
  resultCheck(mustDeny(fn()=>$store->submit('app-one','merchant-one','Demo Store',['BAD'])),'unknown service choice refused');
  resultCheck(mustDeny(fn()=>$store->submit('app-one','merchant-one','Demo Store',['LAYLATY_AI','LAYLATY_AI'])),'duplicate choice refused');
  resultCheck(count($store->listForAdmin('admin-one'))===0,'invalid requests never persisted');
  $a=$store->submit('app-one','merchant-one','ورد افتراضي',['LAYLATY_MARKETPLACE','LAYLATY_AI']);
  resultCheck($a['status']==='PENDING' && $a['version']===0,'submitted application pending and version zero');
  resultCheck(count($a['services'])===2 && $a['services']['LAYLATY_AI']==='SELECTED','chosen services stored before approval');
  resultCheck(mustDeny(fn()=>$store->submit('app-two','merchant-one','New Store',['LAYLATY_POS'])),'duplicate active merchant application rejected');
  resultCheck(mustDeny(fn()=>$store->read('app-one','merchant-other')),'different merchant cannot read application');
  resultCheck(mustDeny(fn()=>$store->listForAdmin('merchant-one')),'merchant not allowed admin queue');
  resultCheck(mustDeny(fn()=>$store->review('app-one','merchant-one',true,0)),'merchant cannot self approve');
  $again=new DemoPersistentMerchantApplications($file,['admin-one','admin-two']);
  resultCheck($again->read('app-one','merchant-one')['services']['LAYLATY_MARKETPLACE']==='SELECTED','selection survives process-style reopen');
  resultCheck(count($again->listForAdmin('admin-two','PENDING'))===1,'admin queue survives reopen');
  resultCheck(mustDeny(fn()=>$again->review('app-one','admin-one',true,1)),'stale approval version rejected');
  resultCheck(mustDeny(fn()=>$again->activate('app-one','admin-one','LAYLATY_AI',0)),'cannot activate before approval');
  $approved=$again->review('app-one','admin-one',true,0);
  resultCheck($approved['status']==='APPROVED' && $approved['version']===1,'admin approval version increments');
  resultCheck($approved['services']['LAYLATY_AI']==='SELECTED','approval does not auto activate services');
  resultCheck(mustDeny(fn()=>$again->review('app-one','admin-two',false,0)),'second admin cannot overwrite approved application');
  resultCheck(mustDeny(fn()=>$again->activate('app-one','admin-one','LAYLATY_POS',1)),'nonselected POS cannot activate');
  $active=$again->activate('app-one','admin-one','LAYLATY_AI',1);
  resultCheck($active['services']['LAYLATY_AI']==='ACTIVE' && $active['version']===2,'selected AI activated on admin action');
  resultCheck($active['services']['LAYLATY_MARKETPLACE']==='SELECTED','other service stays pending');
  resultCheck(count($active['audit'])===3,'submission review and activation recorded in audit');
  resultCheck(mustDeny(fn()=>$again->activate('app-one','admin-one','LAYLATY_AI',1)),'stale activation refused');
  resultCheck(mustDeny(fn()=>$again->activate('app-one','admin-one','LAYLATY_AI',2)),'double activation refused');
  $final=new DemoPersistentMerchantApplications($file,['admin-one']);
  resultCheck($final->read('app-one','merchant-one')['services']['LAYLATY_AI']==='ACTIVE','activation persists after reopen');
  $final->submit('app-rejected','merchant-two','شركة تجريبية',['LAYLATY_HALLS']);
  $rejected=$final->review('app-rejected','admin-one',false,0);
  resultCheck($rejected['status']==='REJECTED','admin can reject application');
  resultCheck(mustDeny(fn()=>$final->activate('app-rejected','admin-one','LAYLATY_HALLS',1)),'rejected service never activates');
  resultCheck(count($final->listForAdmin('admin-one','APPROVED'))===1,'approved admin filter');
  resultCheck(count($final->listForAdmin('admin-one','REJECTED'))===1,'rejected admin filter');
  resultCheck(count($final->listForAdmin('admin-one','PENDING'))===0,'pending admin filter empty');
  echo "TOTAL $count passed".PHP_EOL;
} finally { @unlink($file); }
