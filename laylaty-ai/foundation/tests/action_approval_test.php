<?php
declare(strict_types=1);
require __DIR__ . '/../src/ActionApproval.php';
require __DIR__ . '/../src/ActionApprovalPolicy.php';
use LaylatyAI\Security\ActionApproval;
use LaylatyAI\Security\ActionApprovalPolicy;

$passed=0;
function approvalTest(string $label, bool $condition): void {
    global $passed;
    if (!$condition) throw new RuntimeException('FAILED: '.$label);
    $passed++;
    echo 'PASS '.$label.PHP_EOL;
}
function approvalDenied(callable $fn): bool {
    try {$fn(); return false;}
    catch (DomainException | InvalidArgumentException $e) {return true;}
}
$hash=hash('sha256', '{"booking_id":"test-123"}');
$make=fn(array $changes=[])=>new ActionApproval(
    $changes['approvalId']??'approval-1',
    $changes['tenantId']??'tenant-1',
    $changes['actionId']??'action-1',
    $changes['actionType']??'booking.request',
    $changes['payloadHash']??$hash,
    $changes['requesterId']??'requester-1',
    $changes['approverId']??'manager-1',
    $changes['expiresAt']??2000,
    $changes['status']??'APPROVED',
    $changes['consumedAt']??null,
);
$authorize=fn($approval,$tenant='tenant-1',$action='action-1',$type='booking.request',$payload=null,$now=1000)=>ActionApprovalPolicy::requireApproved($approval,$tenant,$action,$type,$payload??$hash,$now);
$authorize($make());approvalTest('approved exact scoped request',true);
approvalTest('cross-tenant denied',approvalDenied(fn()=>$authorize($make(),'tenant-2')));
approvalTest('different action id denied',approvalDenied(fn()=>$authorize($make(),'tenant-1','action-2')));
approvalTest('different tool denied',approvalDenied(fn()=>$authorize($make(),'tenant-1','action-1','order.create')));
approvalTest('changed payload denied',approvalDenied(fn()=>$authorize($make(),'tenant-1','action-1','booking.request',hash('sha256','changed'))));
approvalTest('expired denied',approvalDenied(fn()=>$authorize($make(),'tenant-1','action-1','booking.request',null,2000)));
approvalTest('pending denied',approvalDenied(fn()=>$authorize($make(['status'=>'PENDING']))));
approvalTest('revoked denied',approvalDenied(fn()=>$authorize($make(['status'=>'REVOKED']))));
approvalTest('consumed denied',approvalDenied(fn()=>$authorize($make(['consumedAt'=>700]))));
approvalTest('self-approval denied',approvalDenied(fn()=>$authorize($make(['approverId'=>'requester-1']))));
approvalTest('malformed hash denied',approvalDenied(fn()=>$make(['payloadHash'=>'bogus'])));
approvalTest('unknown status denied',approvalDenied(fn()=>$make(['status'=>'UNKNOWN'])));
echo "TOTAL $passed passed".PHP_EOL;
