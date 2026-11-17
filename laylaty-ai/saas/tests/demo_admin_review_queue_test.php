<?php
declare(strict_types=1);
require __DIR__.'/../src/DemoLaylatyMerchantOnboarding.php';
use CustomerAI\SaaS\DemoLaylatyMerchantOnboarding;
$count=0;
function verifyDesk(bool $result, string $message): void {
 global $count;
 if (!$result) throw new RuntimeException('FAIL '.$message);
 $count++; echo 'PASS '.$message.PHP_EOL;
}
function blockedDesk(callable $fn): bool {
 try { $fn(); return false; } catch (DomainException | InvalidArgumentException $e) {return true;}
}
$desk=new DemoLaylatyMerchantOnboarding(['admin-main','admin-backup']);
$desk->submit('request-shop-one','owner-one','متجر الورد التجريبي');
$desk->chooseServices('request-shop-one','owner-one',['LAYLATY_MARKETPLACE','LAYLATY_AI']);
$desk->submit('request-shop-two','owner-two','متجر الضيافة التجريبي');
$desk->chooseServices('request-shop-two','owner-two',['LAYLATY_POS','LAYLATY_ACCOUNTING']);
$desk->submit('request-shop-three','owner-three','قاعة تجريبية');
$desk->chooseServices('request-shop-three','owner-three',['LAYLATY_HALLS']);
verifyDesk(count($desk->listForAdmin('admin-main','PENDING'))===3,'admin sees three pending applications');
verifyDesk(count($desk->listForAdmin('admin-backup'))===3,'second admin can read queue');
verifyDesk(blockedDesk(fn()=>$desk->listForAdmin('owner-one')),'merchant cannot inspect admin queue');
verifyDesk(blockedDesk(fn()=>$desk->listForAdmin('admin-main','UNKNOWN')),'invalid status filter rejected');
verifyDesk($desk->readForAdmin('request-shop-one','admin-main')['merchant_id']==='owner-one','admin can inspect exact applicant');
verifyDesk(blockedDesk(fn()=>$desk->readForAdmin('request-shop-one','owner-one')),'merchant blocked from admin detail');
verifyDesk(blockedDesk(fn()=>$desk->readForAdmin('request-missing','admin-main')),'unknown application blocked');
verifyDesk(count($desk->readForAdmin('request-shop-one','admin-main')['services'])===2,'admin sees selected services');
verifyDesk(blockedDesk(fn()=>$desk->review('request-shop-two','owner-two',true)),'merchant cannot self-approve');
$desk->review('request-shop-one','admin-main',true);
verifyDesk(count($desk->listForAdmin('admin-main','PENDING'))===2,'approved application leaves pending');
verifyDesk(count($desk->listForAdmin('admin-main','APPROVED'))===1,'approved appears in approved filter');
verifyDesk($desk->serviceStatus('request-shop-one','owner-one','LAYLATY_AI')==='SELECTED','approval does not activate AI');
verifyDesk(blockedDesk(fn()=>$desk->activate('request-shop-one','owner-one','LAYLATY_AI')),'merchant cannot activate own AI');
verifyDesk(blockedDesk(fn()=>$desk->activate('request-shop-one','admin-main','LAYLATY_POS')),'unselected service not activated');
$desk->activate('request-shop-one','admin-main','LAYLATY_AI');
verifyDesk($desk->serviceStatus('request-shop-one','owner-one','LAYLATY_AI')==='ACTIVE','selected AI activated separately');
verifyDesk($desk->serviceStatus('request-shop-one','owner-one','LAYLATY_MARKETPLACE')==='SELECTED','other chosen service still awaiting activation');
$desk->review('request-shop-two','admin-main',false);
verifyDesk(count($desk->listForAdmin('admin-main','REJECTED'))===1,'rejected queue filtered');
verifyDesk(blockedDesk(fn()=>$desk->activate('request-shop-two','admin-main','LAYLATY_POS')),'rejected application never activates');
verifyDesk(blockedDesk(fn()=>$desk->review('request-shop-one','admin-main',false)),'approved request cannot be re-reviewed');
verifyDesk($desk->read('request-shop-three','owner-three')['status']==='PENDING','third independent request preserved');
echo 'TOTAL '.$count.' passed'.PHP_EOL;
