<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/DemoStoreConnector.php';
require __DIR__.'/../src/DemoLaylatyBridge.php';
require __DIR__.'/../src/DemoProductAnswer.php';
use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\DemoStoreConnector;
use CustomerAI\SaaS\DemoLaylatyBridge;
use CustomerAI\SaaS\DemoProductAnswer;
$count=0;
function checkLaylaty(bool $ok,string $name):void {global $count;if(!$ok)throw new RuntimeException('FAIL '.$name);$count++;echo "PASS $name\n";}
function blockedLaylaty(callable $fn):bool {try{$fn();return false;}catch(InvalidArgumentException|DomainException $e){return true;}}
$directory=new SaasTenantDirectory([
 ['id'=>'laylaty-flowers','name'=>'Synthetic Laylaty flowers','status'=>'ACTIVE'],
 ['id'=>'laylaty-cakes','name'=>'Synthetic Laylaty cakes','status'=>'ACTIVE']
],[
 ['tenant_id'=>'laylaty-flowers','user_id'=>'owner-flowers','permissions'=>['knowledge.manage','conversation.read'],'active'=>true],
 ['tenant_id'=>'laylaty-cakes','user_id'=>'owner-cakes','permissions'=>['knowledge.manage','conversation.read'],'active'=>true]
]);
$connector=new DemoStoreConnector($directory);
$connector->addConnection('laylaty-flowers','owner-flowers','laylaty-flower-link','generic',str_repeat('a',40),1000);
$connector->addConnection('laylaty-cakes','owner-cakes','laylaty-cake-link','generic',str_repeat('b',40),1000);
$flowers=['store_id'=>'laylaty-flowers','event_id'=>'first-demo-0001','product_id'=>'rose-01','title'=>'باقة ورد افتراضية','price_halalas'=>14500,'currency'=>'SAR','available_units'=>7,'revision'=>1,
 'customer_phone'=>'SHOULD_NOT_LEAK'];
$raw=DemoLaylatyBridge::mapProduct('laylaty-flowers',$flowers);
checkLaylaty(str_contains($raw,'"price_minor":14500'),'price mapped to halalas');
checkLaylaty(!str_contains($raw,'customer_phone') && !str_contains($raw,'SHOULD_NOT_LEAK'),'customer fields discarded');
checkLaylaty(blockedLaylaty(fn()=>DemoLaylatyBridge::mapProduct('laylaty-cakes',$flowers)),'cross-store snapshot refused');
$sign=static fn(string $body,string $secret):string=>hash_hmac('sha256','1000.'.$body,$secret);
checkLaylaty($connector->receive('laylaty-flower-link',$raw,$sign($raw,str_repeat('a',40)),1000,1000)==='UPDATED','first Laylaty snapshot accepted by generic demo connector');
checkLaylaty(count($connector->catalog('laylaty-cakes','owner-cakes'))===0,'other Laylaty store catalog empty');
$answer=(new DemoProductAnswer($connector))->answer('laylaty-flowers','owner-flowers','laylaty-flower-link','rose-01');
checkLaylaty(str_contains($answer,'145.00') && str_contains($answer,'7'),'customer answer uses mapped price and quantity');
checkLaylaty(blockedLaylaty(fn()=>(new DemoProductAnswer($connector))->answer('laylaty-cakes','owner-cakes','laylaty-flower-link','rose-01')),'answer cannot leak across Laylaty stores');
checkLaylaty($connector->receive('laylaty-flower-link',$raw,$sign($raw,str_repeat('a',40)),1000,1000)==='DUPLICATE','duplicate snapshot id ignored');
$invalid=$flowers;$invalid['revision']=0;
checkLaylaty(blockedLaylaty(fn()=>DemoLaylatyBridge::mapProduct('laylaty-flowers',$invalid)),'invalid revision rejected');
$invalid=$flowers;$invalid['price_halalas']=-100;
checkLaylaty(blockedLaylaty(fn()=>DemoLaylatyBridge::mapProduct('laylaty-flowers',$invalid)),'negative price rejected');
$invalid=$flowers;$invalid['available_units']='unlimited';
checkLaylaty(blockedLaylaty(fn()=>DemoLaylatyBridge::mapProduct('laylaty-flowers',$invalid)),'noninteger stock rejected');
$cakes=['store_id'=>'laylaty-cakes','event_id'=>'first-demo-0002','product_id'=>'cake-01','title'=>'كيك افتراضي','price_halalas'=>25000,'currency'=>'SAR','available_units'=>2,'revision'=>1];
$raw2=DemoLaylatyBridge::mapProduct('laylaty-cakes',$cakes);
checkLaylaty($connector->receive('laylaty-cake-link',$raw2,$sign($raw2,str_repeat('b',40)),1000,1000)==='UPDATED','second Laylaty store can update separately');
checkLaylaty(count($connector->catalog('laylaty-flowers','owner-flowers'))===1 && count($connector->catalog('laylaty-cakes','owner-cakes'))===1,'both isolated catalogues intact');
echo "TOTAL $count passed\n";
