<?php
declare(strict_types=1);
require __DIR__.'/../src/DemoLaylatyMerchantOnboarding.php';
use CustomerAI\SaaS\DemoLaylatyMerchantOnboarding;
$count=0;
function checkOnboard(bool $ok,string $description):void {
    global $count;
    if (!$ok) throw new RuntimeException('FAIL: '.$description);
    $count++; echo 'PASS '.$description.PHP_EOL;
}
function deniedOnboard(callable $callback):bool {
    try {$callback();return false;}
    catch(DomainException|InvalidArgumentException $e){return true;}
}
$f=new DemoLaylatyMerchantOnboarding(['laylaty-admin']);
$entry=$f->submit('join-request-001','merchant-owner','متجر تجريبي');
checkOnboard($entry['status']==='PENDING','registration starts awaiting review');
checkOnboard(count($entry['available_services'])===5,'five choices visible before approval');
checkOnboard($entry['services']===[],'services unselected initially');
checkOnboard(deniedOnboard(fn()=>$f->review('join-request-001','laylaty-admin',true)),'no approval before choosing services');
checkOnboard(deniedOnboard(fn()=>$f->activate('join-request-001','laylaty-admin','LAYLATY_AI')),'no service activation before approval');
checkOnboard(deniedOnboard(fn()=>$f->chooseServices('join-request-001','other-merchant',['LAYLATY_AI'])),'another merchant cannot choose services');
checkOnboard(deniedOnboard(fn()=>$f->chooseServices('join-request-001','merchant-owner',['LAYLATY_AI','LAYLATY_AI'])),'duplicate selection rejected');
checkOnboard(deniedOnboard(fn()=>$f->chooseServices('join-request-001','merchant-owner',['UNKNOWN'])),'unknown service rejected');
$selection=$f->chooseServices('join-request-001','merchant-owner',['LAYLATY_MARKETPLACE','LAYLATY_AI']);
checkOnboard(count($selection['services'])===2,'multiple services chosen at registration');
checkOnboard($selection['services']['LAYLATY_AI']==='SELECTED','AI service selected but not activated');
checkOnboard($selection['status']==='PENDING','choice does not bypass admin approval');
checkOnboard(deniedOnboard(fn()=>$f->review('join-request-001','merchant-owner',true)),'merchant cannot self-approve');
$approved=$f->review('join-request-001','laylaty-admin',true);
checkOnboard($approved['status']==='APPROVED','administrator approves application');
checkOnboard($f->serviceStatus('join-request-001','merchant-owner','LAYLATY_AI')==='SELECTED','selected AI service awaits provisioning');
checkOnboard($f->serviceStatus('join-request-001','merchant-owner','LAYLATY_POS')==='NOT_SELECTED','unselected POS remains disabled');
checkOnboard(deniedOnboard(fn()=>$f->activate('join-request-001','laylaty-admin','LAYLATY_POS')),'unselected service cannot activate');
checkOnboard(deniedOnboard(fn()=>$f->chooseServices('join-request-001','merchant-owner',['LAYLATY_POS'])),'approved service selection cannot be silently altered');
$f->activate('join-request-001','laylaty-admin','LAYLATY_AI');
checkOnboard($f->serviceStatus('join-request-001','merchant-owner','LAYLATY_AI')==='ACTIVE','only provisioned selected service becomes active');
checkOnboard(deniedOnboard(fn()=>$f->activate('join-request-001','laylaty-admin','LAYLATY_AI')),'double activation refused');
$rejected=$f->submit('join-request-002','merchant-two','شركة أخرى تجريبية');
checkOnboard(count($rejected['available_services'])===5,'second merchant also sees choices at registration');
$f->chooseServices('join-request-002','merchant-two',['LAYLATY_ACCOUNTING']);
$f->review('join-request-002','laylaty-admin',false);
checkOnboard(deniedOnboard(fn()=>$f->activate('join-request-002','laylaty-admin','LAYLATY_ACCOUNTING')),'rejected applicant cannot activate');
checkOnboard(deniedOnboard(fn()=>$f->chooseServices('join-request-002','merchant-two',['LAYLATY_AI'])),'rejected applicant cannot change selections');
checkOnboard(deniedOnboard(fn()=>$f->read('join-request-001','merchant-two')),'merchant application isolation');
echo 'TOTAL '.$count.' passed'.PHP_EOL;
