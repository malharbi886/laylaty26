<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/SubscriptionEntitlement.php';
require __DIR__.'/../../foundation/src/ConversationStateMachine.php';
require __DIR__.'/../src/DemoConversationWorkspace.php';
use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\DemoConversationWorkspace;
$count = 0;
function pass(bool $condition, string $name): void {
    global $count;
    if (!$condition) throw new RuntimeException('FAILED '.$name);
    $count++; echo 'PASS '.$name.PHP_EOL;
}
function blocked(callable $fn): bool {
    try { $fn(); return false; } catch (DomainException | InvalidArgumentException $e) { return true; }
}
$directory = new SaasTenantDirectory([
    ['id'=>'demo-tenant-a','name'=>'شركة أ','status'=>'ACTIVE'],
    ['id'=>'demo-tenant-b','name'=>'شركة ب','status'=>'ACTIVE'],
    ['id'=>'demo-tenant-c','name'=>'شركة ج','status'=>'SUSPENDED'],
], [
    ['tenant_id'=>'demo-tenant-a','user_id'=>'owner-a','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
    ['tenant_id'=>'demo-tenant-a','user_id'=>'staff-a','permissions'=>['conversation.read','conversation.write'],'active'=>true],
    ['tenant_id'=>'demo-tenant-b','user_id'=>'owner-b','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
    ['tenant_id'=>'demo-tenant-c','user_id'=>'owner-c','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
    ['tenant_id'=>'demo-tenant-b','user_id'=>'locked-b','permissions'=>['conversation.read'],'active'=>false],
]);
$features=['conversation.read','ai.reply'];
$sub = static fn(string $tenant): array=>['tenant_id'=>$tenant,'status'=>'ACTIVE','access_until'=>5000,'features'=>$features];
$workspace = new DemoConversationWorkspace($directory, [
    ['id'=>'demo-chat-a','tenant_id'=>'demo-tenant-a','customer_id'=>'customer-a','status'=>'AI_HANDLING','messages'=>[]],
    ['id'=>'demo-chat-b','tenant_id'=>'demo-tenant-b','customer_id'=>'customer-b','status'=>'HUMAN_HANDLING','messages'=>[]],
    ['id'=>'demo-chat-c','tenant_id'=>'demo-tenant-c','customer_id'=>'customer-c','status'=>'NEW','messages'=>[]],
], ['demo-tenant-a'=>$sub('demo-tenant-a'), 'demo-tenant-b'=>$sub('demo-tenant-b'), 'demo-tenant-c'=>$sub('demo-tenant-c')]);
pass(count($workspace->listForTenant('demo-tenant-a','owner-a',1000))===1,'tenant A only lists A');
pass(count($workspace->listForTenant('demo-tenant-b','owner-b',1000))===1,'tenant B only lists B');
pass(blocked(fn()=>$workspace->read('demo-tenant-a','owner-a','demo-chat-b',1000)),'cross-tenant chat read denied');
pass(blocked(fn()=>$workspace->read('demo-tenant-b','owner-b','demo-chat-a',1000)),'reverse cross-tenant read denied');
pass(blocked(fn()=>$workspace->listForTenant('demo-tenant-c','owner-c',1000)),'suspended organization denied');
pass(blocked(fn()=>$workspace->listForTenant('demo-tenant-b','locked-b',1000)),'suspended user denied');
pass(blocked(fn()=>$workspace->listForTenant('demo-tenant-a','owner-a',5000)),'expired subscription denied');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-a','staff-a','demo-chat-a',fn()=> 'x',1000)),'non-AI employee cannot invoke agent');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-a','owner-a','demo-chat-b',fn()=> 'x',1000)),'cross-tenant AI denied');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-b','owner-b','demo-chat-b',fn()=> 'x',1000)),'AI blocked during human handling');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-a','owner-a','demo-chat-a',fn()=> '',1000)),'empty verified knowledge rejected');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-a','owner-a','demo-chat-a',fn()=> str_repeat('a',4001),1000)),'oversized response rejected');
pass(count($workspace->read('demo-tenant-a','owner-a','demo-chat-a',1000)['messages'])===0,'rejected output not stored');
$message=$workspace->agentReply('demo-tenant-a','owner-a','demo-chat-a',fn()=> 'السعر التجريبي المعتمد 100 ريال',1000);
pass($message['provenance']==='TRUSTED_DEMO_SOURCE','agent reply contains provenance');
pass(count($workspace->read('demo-tenant-a','owner-a','demo-chat-a',1000)['messages'])===1,'valid agent reply saved in demo memory');
pass($workspace->requestHandoff('demo-tenant-a','owner-a','demo-chat-a',1000)==='HUMAN_REQUIRED','human handoff requested');
pass(blocked(fn()=>$workspace->agentReply('demo-tenant-a','owner-a','demo-chat-a',fn()=> 'x',1000)),'AI silenced after handoff');
pass($workspace->acceptHandoff('demo-tenant-a','staff-a','demo-chat-a',1000)==='HUMAN_HANDLING','human accepts conversation');
pass(blocked(fn()=>$workspace->acceptHandoff('demo-tenant-a','staff-a','demo-chat-a',1000)),'duplicate handoff blocked');
pass(blocked(fn()=>$workspace->humanReply('demo-tenant-a','staff-a','demo-chat-b','x',1000)),'cross-tenant human reply blocked');
pass(blocked(fn()=>$workspace->humanReply('demo-tenant-a','staff-a','demo-chat-a','   ',1000)),'empty human reply rejected');
$human=$workspace->humanReply('demo-tenant-a','staff-a','demo-chat-a','معك موظف خدمة العملاء',1000);
pass($human['author_id']==='staff-a','human reply attributed to demo member');
pass(count($workspace->read('demo-tenant-a','owner-a','demo-chat-a',1000)['messages'])===2,'inbox contains two messages');
pass(count($workspace->read('demo-tenant-b','owner-b','demo-chat-b',1000)['messages'])===0,'tenant B messages unchanged');
pass(blocked(fn()=>$workspace->read('demo-tenant-a','owner-a','not-found',1000)),'unknown conversation blocked');
pass(blocked(fn()=>new DemoConversationWorkspace($directory,[['id'=>'demo-chat-a','tenant_id'=>'demo-tenant-a','customer_id'=>'x','status'=>'AI_HANDLING','messages'=>[['speaker'=>'ai']]]],[])),'unsafe pre-filled messages rejected');
echo 'TOTAL '.$count.' passed'.PHP_EOL;
