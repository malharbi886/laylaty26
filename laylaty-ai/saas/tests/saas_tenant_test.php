<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/SubscriptionEntitlement.php';
use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\SubscriptionEntitlement;
$count=0;
function check(bool $condition, string $name): void {global $count; if(!$condition) throw new RuntimeException('FAIL: '.$name); $count++; echo "PASS $name\n";}
function denied(callable $call): bool {try {$call(); return false;} catch (DomainException | InvalidArgumentException $e) {return true;}}
$directory=new SaasTenantDirectory([
 ['id'=>'demo-retail-001','name'=>'Synthetic Retail','status'=>'ACTIVE'],
 ['id'=>'demo-business-002','name'=>'Synthetic Company','status'=>'ACTIVE'],
 ['id'=>'demo-paused-003','name'=>'Synthetic Paused','status'=>'SUSPENDED']
],[
 ['tenant_id'=>'demo-retail-001','user_id'=>'owner-a','permissions'=>['conversation.read','knowledge.manage','ai.reply'],'active'=>true],
 ['tenant_id'=>'demo-retail-001','user_id'=>'staff-a','permissions'=>['conversation.read'],'active'=>true],
 ['tenant_id'=>'demo-business-002','user_id'=>'owner-b','permissions'=>['conversation.read','ai.reply'],'active'=>true],
 ['tenant_id'=>'demo-business-002','user_id'=>'inactive-b','permissions'=>['conversation.read'],'active'=>false],
 ['tenant_id'=>'demo-paused-003','user_id'=>'owner-c','permissions'=>['conversation.read'],'active'=>true]
]);
$principal=$directory->authorize('demo-retail-001','owner-a','conversation.read');
check($principal['tenant_id']==='demo-retail-001','owner authorized only in own tenant');
check(denied(fn()=>$directory->authorize('demo-business-002','owner-a','conversation.read')),'owner cannot read another tenant');
check(denied(fn()=>$directory->authorize('demo-retail-001','staff-a','knowledge.manage')),'staff cannot manage knowledge');
check(denied(fn()=>$directory->authorize('demo-business-002','inactive-b','conversation.read')),'inactive member blocked');
check(denied(fn()=>$directory->authorize('demo-paused-003','owner-c','conversation.read')),'suspended tenant blocked');
check(denied(fn()=>$directory->authorize('missing-tenant','owner-a','conversation.read')),'unknown tenant blocked');
SaasTenantDirectory::assertResourceTenant($principal,'demo-retail-001');
check(true,'own resource allowed');
check(denied(fn()=>SaasTenantDirectory::assertResourceTenant($principal,'demo-business-002')),'cross tenant resource blocked');
check(denied(fn()=>new SaasTenantDirectory([['id'=>'demo-retail-001','status'=>'ACTIVE'],['id'=>'demo-retail-001','status'=>'ACTIVE']],[])),'duplicate tenant rejected');
check(denied(fn()=>new SaasTenantDirectory([['id'=>'demo-retail-001','status'=>'ACTIVE']],[['tenant_id'=>'demo-retail-001','user_id'=>'x','permissions'=>['all.*'],'active'=>true]])),'wildcard permission rejected');
$sub=['tenant_id'=>'demo-retail-001','status'=>'TRIAL','access_until'=>2000,'features'=>['conversation.read','ai.reply']];
SubscriptionEntitlement::requireFeature($principal,$sub,'ai.reply',1000);
check(true,'active trial enables explicitly granted feature');
check(denied(fn()=>SubscriptionEntitlement::requireFeature($principal,$sub,'channels.whatsapp',1000)),'non-entitled feature blocked');
check(denied(fn()=>SubscriptionEntitlement::requireFeature($principal,$sub,'ai.reply',2000)),'expired trial blocked at boundary');
check(denied(fn()=>SubscriptionEntitlement::requireFeature($principal,[...$sub,'tenant_id'=>'demo-business-002'],'ai.reply',1000)),'cross tenant subscription blocked');
check(denied(fn()=>SubscriptionEntitlement::requireFeature($principal,[...$sub,'status'=>'CANCELLED'],'ai.reply',1000)),'cancelled subscription blocked');
SubscriptionEntitlement::requireAvailableQuota(9,10);
check(true,'quota below limit allowed');
check(denied(fn()=>SubscriptionEntitlement::requireAvailableQuota(10,10)),'quota exhausted rejected');
check(denied(fn()=>SubscriptionEntitlement::requireAvailableQuota(-1,10)),'negative usage rejected');
echo "TOTAL $count passed\n";
