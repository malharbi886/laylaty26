<?php
declare(strict_types=1);
require __DIR__.'/../src/DemoPersistentInbox.php';
require __DIR__.'/../../foundation/src/ConversationStateMachine.php';
use CustomerAI\SaaS\DemoPersistentInbox;
$passed=0;
function ok(bool $condition,string $label):void {global $passed;if(!$condition)throw new RuntimeException('FAIL '.$label);$passed++;echo "PASS $label\n";}
function rejected(callable $fn):bool {try{$fn();return false;}catch(DomainException|InvalidArgumentException $e){return true;}}
$path=tempnam(sys_get_temp_dir(),'saas-demo-');
if($path===false) throw new RuntimeException('Cannot create temp fixture');
try {
    $db=new DemoPersistentInbox($path);
    $db->create('tenant-one','conversation-one','customer-one');
    $db->create('tenant-two','conversation-two','customer-two');
    ok(count($db->listForTenant('tenant-one'))===1,'tenant one scoped list');
    ok(count($db->listForTenant('tenant-two'))===1,'tenant two scoped list');
    ok(rejected(fn()=>$db->get('tenant-two','conversation-one')),'cross tenant read denied');
    ok(rejected(fn()=>$db->transition('tenant-two','conversation-one',0,'AI_HANDLING')),'cross tenant change denied');
    ok(rejected(fn()=>$db->create('tenant-two','conversation-one','customer-three')),'duplicate conversation denied');
    ok(rejected(fn()=>$db->appendAgentReply('tenant-one','conversation-one',0,'hello')),'no AI reply in NEW');
    $current=$db->transition('tenant-one','conversation-one',0,'AI_HANDLING');
    ok($current['version']===1,'transition increments version');
    ok(rejected(fn()=>$db->transition('tenant-one','conversation-one',0,'CLOSED')),'stale change denied');
    $current=$db->appendAgentReply('tenant-one','conversation-one',1,'رسالة اختبار');
    ok(count($current['messages'])===1,'message stored');
    ok($current['version']===2,'message increments version');
    ok(rejected(fn()=>$db->appendAgentReply('tenant-one','conversation-one',1,'retry')),'stale retry denied');
    $reopened=new DemoPersistentInbox($path);
    ok(count($reopened->get('tenant-one','conversation-one')['messages'])===1,'message survives reopening');
    ok(count($reopened->listForTenant('tenant-two'))===1,'other tenant preserved');
    $current=$reopened->transition('tenant-one','conversation-one',2,'HUMAN_REQUIRED');
    ok($current['status']==='HUMAN_REQUIRED','handoff persisted');
    ok(rejected(fn()=>$reopened->appendAgentReply('tenant-one','conversation-one',3,'blocked')),'AI silenced after handoff');
    ok(rejected(fn()=>$reopened->transition('tenant-one','conversation-one',3,'AI_HANDLING')),'invalid reverse transition denied');
    $data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    ok(count($data['conversations'])===2,'both synthetic tenants preserved');
    ok(rejected(fn()=>$reopened->get('tenant-one','conversation-two')),'reverse cross tenant read denied');
    ok(rejected(fn()=>$reopened->create('Wrong Tenant','conversation-three','customer-three')),'invalid tenant name denied');
    ok($reopened->get('tenant-one','conversation-one')['version']===3,'version persists');
    echo "TOTAL $passed passed\n";
} finally { @unlink($path); }
