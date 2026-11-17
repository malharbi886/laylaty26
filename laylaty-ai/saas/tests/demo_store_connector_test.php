<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/DemoStoreConnector.php';
use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\DemoStoreConnector;
$pass=0;
function checkConnector(bool $value,string $label):void {
 global $pass;
 if (!$value) throw new RuntimeException('FAIL '.$label);
 $pass++; echo 'PASS '.$label.PHP_EOL;
}
function deniedConnector(callable $fn):bool {
 try { $fn(); return false; }
 catch (DomainException | InvalidArgumentException | JsonException $e) { return true; }
}
$d=new SaasTenantDirectory(
 [
  ['id'=>'tenant-flower','name'=>'Flowers (synthetic)','status'=>'ACTIVE'],
  ['id'=>'tenant-shoes','name'=>'Shoes (synthetic)','status'=>'ACTIVE'],
 ],
 [
  ['tenant_id'=>'tenant-flower','user_id'=>'flower-owner','permissions'=>['knowledge.manage','conversation.read'],'active'=>true],
  ['tenant_id'=>'tenant-shoes','user_id'=>'shoes-owner','permissions'=>['knowledge.manage','conversation.read'],'active'=>true],
  ['tenant_id'=>'tenant-flower','user_id'=>'flower-view','permissions'=>['conversation.read'],'active'=>true],
 ]
);
$c=new DemoStoreConnector($d);
$secret1=str_repeat('a',40);
$secret2=str_repeat('b',40);
$c->addConnection('tenant-flower','flower-owner','connection-flower','generic',$secret1,1000);
$c->addConnection('tenant-shoes','shoes-owner','connection-shoes','generic',$secret2,1000);
checkConnector(true,'two independent demo store connections');
checkConnector(deniedConnector(fn()=>$c->addConnection('tenant-flower','flower-view','connection-extra','generic',$secret1,1000)),'read-only staff cannot connect store');
checkConnector(deniedConnector(fn()=>$c->addConnection('tenant-flower','shoes-owner','connection-extra','generic',$secret1,1000)),'another company cannot connect store');
checkConnector(deniedConnector(fn()=>$c->addConnection('tenant-flower','flower-owner','connection-flower','generic',$secret1,1000)),'duplicate connection blocked');
checkConnector(deniedConnector(fn()=>$c->addConnection('tenant-flower','flower-owner','connection-salla','salla',$secret1,1000)),'unimplemented provider cannot be activated');
$now=1000;
$base=['event_id'=>'flower0001','type'=>'product.upsert','product'=>['id'=>'sku1','name'=>'باقة ورد تجريبية','price_minor'=>10500,'currency'=>'SAR','stock'=>3,'version'=>1]];
$encode=static fn(array $data):string=>json_encode($data,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
$sign=static fn(string $body,int $stamp,string $secret):string=>hash_hmac('sha256',$stamp.'.'.$body,$secret);
$body=$encode($base);
checkConnector($c->receive('connection-flower',$body,$sign($body,1000,$secret1),1000,$now)==='UPDATED','signed stock update accepted');
checkConnector(count($c->catalog('tenant-flower','flower-owner'))===1,'own product visible');
checkConnector(count($c->catalog('tenant-shoes','shoes-owner'))===0,'other store catalog empty');
checkConnector(deniedConnector(fn()=>$c->verifiedProduct('tenant-shoes','shoes-owner','connection-flower','sku1')),'other store cannot query product');
checkConnector(deniedConnector(fn()=>$c->verifiedProduct('tenant-flower','shoes-owner','connection-flower','sku1')),'unrelated user cannot query product');
checkConnector($c->verifiedProduct('tenant-flower','flower-view','connection-flower','sku1')['price_minor']===10500,'read-only own staff can inspect validated price');
checkConnector($c->receive('connection-flower',$body,$sign($body,1000,$secret1),1000,$now)==='DUPLICATE','webhook replay deduplicated');
checkConnector(deniedConnector(fn()=>$c->receive('connection-flower',$body,$sign($body,1000,$secret2),1000,$now)),'wrong secret rejected');
checkConnector(deniedConnector(fn()=>$c->receive('connection-flower',$body,$sign($body,1000,$secret1),1000,1600)),'stale timestamp rejected');
checkConnector(deniedConnector(fn()=>$c->receive('connection-flower',$body,$sign($body,1001,$secret1),1000,$now)),'timestamp tamper rejected');
checkConnector(deniedConnector(fn()=>$c->receive('unknown-connection',$body,$sign($body,1000,$secret1),1000,$now)),'unknown connection rejected');
$changed=$base; $changed['event_id']='flower0002';$changed['product']['price_minor']=500;$changed['product']['version']=0;
$b=$encode($changed);
checkConnector(deniedConnector(fn()=>$c->receive('connection-flower',$b,$sign($b,1000,$secret1),1000,$now)),'invalid product version rejected');
$changed['product']['version']=2;$changed['product']['stock']=0;
$b=$encode($changed);
checkConnector($c->receive('connection-flower',$b,$sign($b,1000,$secret1),1000,$now)==='UPDATED','versioned price and stock update accepted');
checkConnector($c->verifiedProduct('tenant-flower','flower-owner','connection-flower','sku1')['stock']===0,'stock updated to zero');
$older=$base;$older['event_id']='flower0003';
$b=$encode($older);
checkConnector($c->receive('connection-flower',$b,$sign($b,1000,$secret1),1000,$now)==='STALE','out-of-order price update rejected');
checkConnector($c->verifiedProduct('tenant-flower','flower-owner','connection-flower','sku1')['price_minor']===500,'stale update did not overwrite price');
$other=$base;$other['event_id']='flower0001';$other['product']['name']='Shoes test';$other['product']['price_minor']=2500;
$b=$encode($other);
checkConnector($c->receive('connection-shoes',$b,$sign($b,1000,$secret2),1000,$now)==='UPDATED','same event id across other connection allowed');
checkConnector($c->verifiedProduct('tenant-shoes','shoes-owner','connection-shoes','sku1')['price_minor']===2500,'independent same SKU different prices');
checkConnector(deniedConnector(fn()=>$c->deactivate('tenant-flower','shoes-owner','connection-flower')),'other company cannot disconnect');
$c->deactivate('tenant-flower','flower-owner','connection-flower');
checkConnector(deniedConnector(fn()=>$c->receive('connection-flower',$body,$sign($body,1000,$secret1),1000,$now)),'disabled connection rejects sync');
checkConnector(deniedConnector(fn()=>$c->verifiedProduct('tenant-flower','flower-owner','connection-flower','sku1')),'disabled connection blocks verified lookup');
checkConnector(count($c->catalog('tenant-shoes','shoes-owner'))===1,'another store unaffected');
echo 'TOTAL '.$pass.' passed'.PHP_EOL;
