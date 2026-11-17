<?php
declare(strict_types=1);
require __DIR__.'/../src/TenantContext.php';
require __DIR__.'/../src/TenantMembership.php';
require __DIR__.'/../src/ActionApproval.php';
require __DIR__.'/../src/ActionApprovalPolicy.php';
require __DIR__.'/../src/ActionDispatchDecision.php';
require __DIR__.'/../src/OutboundOperation.php';
use LaylatyAI\Security\{
    TenantContext, TenantMembership, ActionApproval,
    ActionDispatchDecision, OutboundOperation
};
$passes = 0;
function verify(bool $ok, string $name): void {
    global $passes;
    if (!$ok) throw new RuntimeException('FAILED '.$name);
    $passes++;
    echo "PASS $name\n";
}
function isDenied(callable $run): bool {
    try { $run(); return false; }
    catch (DomainException | RuntimeException | InvalidArgumentException $e) { return true; }
}
$tenant = new TenantContext('tenant-A');
$member = new TenantMembership('staff-1', 'tenant-A', ['action.execute']);
$digest = hash('sha256','{"booking":"draft-1"}');
$approval = new ActionApproval('approval-1','tenant-A','action-1','booking.request',$digest,'customer-1','manager-1',3000,'APPROVED');
$check = fn($t,$m,$status,$a,$id,$hash) =>
    ActionDispatchDecision::authorize($t,$m,'action.execute',$status,$a,$id,'booking.request',$hash,1000);
$check($tenant,$member,'AI_HANDLING',$approval,'action-1',$digest);
verify(true,'approved authorization preflight');
verify(isDenied(fn()=>$check($tenant,$member,'HUMAN_HANDLING',$approval,'action-1',$digest)),'human controlled blocks agent');
verify(isDenied(fn()=>$check(new TenantContext('tenant-B'),$member,'AI_HANDLING',$approval,'action-1',$digest)),'cross tenant denied');
verify(isDenied(fn()=>$check($tenant,new TenantMembership('staff-2','tenant-A',[]),'AI_HANDLING',$approval,'action-1',$digest)),'missing permission denied');
verify(isDenied(fn()=>$check($tenant,$member,'AI_HANDLING',$approval,'action-other',$digest)),'different action denied');
verify(isDenied(fn()=>$check($tenant,$member,'AI_HANDLING',$approval,'action-1',hash('sha256','changed'))),'changed payload denied');
$operation = new OutboundOperation('tenant-A','op-1','booking.request',$digest,'request-1');
verify($operation->dedupeKey() === (new OutboundOperation('tenant-A','op-2','booking.request',$digest,'request-1'))->dedupeKey(),'retry shares dedupe key');
verify($operation->dedupeKey() !== (new OutboundOperation('tenant-B','op-1','booking.request',$digest,'request-1'))->dedupeKey(),'cross tenant dedupe namespace');
verify(isDenied(fn()=>new OutboundOperation('tenant-A','op-1','booking.request','invalid','request-1')),'malformed payload digest rejected');
echo "TOTAL $passes passed\n";
