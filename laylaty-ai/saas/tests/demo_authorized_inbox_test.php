<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/SubscriptionEntitlement.php';
require __DIR__.'/../../foundation/src/ConversationStateMachine.php';
require __DIR__.'/../src/DemoPersistentInbox.php';
require __DIR__.'/../src/DemoAuthorizedInbox.php';

use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\DemoPersistentInbox;
use CustomerAI\SaaS\DemoAuthorizedInbox;

$pass = 0;
function checkAuthorized(bool $good, string $name): void {
    global $pass;
    if (!$good) throw new RuntimeException('FAILED '.$name);
    $pass++;
    echo 'PASS '.$name.PHP_EOL;
}
function blockedAuthorized(callable $call): bool {
    try { $call(); return false; }
    catch (DomainException | InvalidArgumentException $e) { return true; }
}
$directory = new SaasTenantDirectory(
    [
        ['id'=>'store-one','name'=>'Store One','status'=>'ACTIVE'],
        ['id'=>'store-two','name'=>'Store Two','status'=>'ACTIVE'],
        ['id'=>'store-paused','name'=>'Paused','status'=>'SUSPENDED'],
    ],
    [
        ['tenant_id'=>'store-one','user_id'=>'manager-one','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
        ['tenant_id'=>'store-one','user_id'=>'viewer-one','permissions'=>['conversation.read'],'active'=>true],
        ['tenant_id'=>'store-two','user_id'=>'manager-two','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
        ['tenant_id'=>'store-two','user_id'=>'disabled-two','permissions'=>['conversation.read'],'active'=>false],
        ['tenant_id'=>'store-paused','user_id'=>'manager-paused','permissions'=>['conversation.read','conversation.write','ai.reply'],'active'=>true],
    ]
);
$subscription = static fn(string $tenant, string $status='ACTIVE', int $until=9999): array =>
    ['tenant_id'=>$tenant, 'status'=>$status, 'access_until'=>$until,
    'features'=>['conversation.read','ai.reply']];
$plans = [
    'store-one'=>$subscription('store-one'),
    'store-two'=>$subscription('store-two'),
    'store-paused'=>$subscription('store-paused')
];
$path = tempnam(sys_get_temp_dir(), 'demo-inbox-');
if ($path === false) throw new RuntimeException('No test file');
try {
    $inbox = new DemoPersistentInbox($path);
    $service = new DemoAuthorizedInbox($directory, $inbox, $plans);
    $service->open('store-one','manager-one','chat-one','customer-one',100);
    $service->open('store-two','manager-two','chat-two','customer-two',100);
    checkAuthorized(count($service->list('store-one','manager-one',100))===1,'store one reads own list');
    checkAuthorized(count($service->list('store-two','manager-two',100))===1,'store two reads own list');
    checkAuthorized(blockedAuthorized(fn()=>$service->read('store-one','manager-one','chat-two',100)),'cross-store read denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->read('store-two','manager-two','chat-one',100)),'reverse cross-store read denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->list('store-one','manager-two',100)),'member of different store denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->list('store-two','disabled-two',100)),'disabled staff denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->list('store-paused','manager-paused',100)),'paused store denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->list('store-one','manager-one',9999)),'expired subscription denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->open('store-one','viewer-one','chat-bad','customer-one',100)),'read-only employee cannot open');
    checkAuthorized(blockedAuthorized(fn()=>$service->changeStatus('store-one','viewer-one','chat-one',0,'AI_HANDLING',100)),'read-only employee cannot change state');
    $state = $service->changeStatus('store-one','manager-one','chat-one',0,'AI_HANDLING',100);
    checkAuthorized($state['status']==='AI_HANDLING' && $state['version']===1,'authorized transition to AI');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-one','viewer-one','chat-one',1,fn()=>'hello',100)),'read-only employee cannot invoke AI');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-two','manager-two','chat-one',1,fn()=>'hello',100)),'cross-store AI denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-one','manager-one','chat-one',1,fn()=>null,100)),'missing trusted response denied');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-one','manager-one','chat-one',1,fn()=>'',100)),'blank trusted response denied');
    $msg = $service->aiReply('store-one','manager-one','chat-one',1,
        fn(string $tenant,string $conversation)=>$tenant==='store-one' && $conversation==='chat-one'
            ? 'عرض سعر وهمي مصرح للشركة الأولى' : null,100);
    checkAuthorized(count($msg['messages'])===1 && $msg['version']===2,'verified callback persisted');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-one','manager-one','chat-one',1,fn()=>'retry',100)),'stale AI retry denied');
    $state = $service->changeStatus('store-one','manager-one','chat-one',2,'HUMAN_REQUIRED',100);
    checkAuthorized($state['status']==='HUMAN_REQUIRED','human handoff persisted');
    checkAuthorized(blockedAuthorized(fn()=>$service->aiReply('store-one','manager-one','chat-one',3,fn()=>'unsafe',100)),'AI cannot answer after handoff');
    $reopened = new DemoAuthorizedInbox($directory, new DemoPersistentInbox($path), $plans);
    checkAuthorized(count($reopened->read('store-one','manager-one','chat-one',100)['messages'])===1,'message persists between instances');
    checkAuthorized(count($reopened->list('store-two','manager-two',100))===1,'second store persists unchanged');
    checkAuthorized(blockedAuthorized(fn()=>$reopened->read('store-two','manager-two','chat-one',100)),'tenant isolation persists after reopen');
    checkAuthorized(blockedAuthorized(fn()=>$reopened->open('store-one','viewer-one','chat-other','customer-other',100)),'viewer write denied after reopen');
    checkAuthorized($reopened->read('store-one','viewer-one','chat-one',100)['status']==='HUMAN_REQUIRED','authorized read-only access allowed');
    echo 'TOTAL '.$pass.' passed'.PHP_EOL;
} finally { @unlink($path); }
