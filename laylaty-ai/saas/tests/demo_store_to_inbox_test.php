<?php
declare(strict_types=1);
require __DIR__.'/../src/SaasTenantDirectory.php';
require __DIR__.'/../src/DemoStoreConnector.php';
require __DIR__.'/../src/DemoProductAnswer.php';
require __DIR__.'/../src/SubscriptionEntitlement.php';
require __DIR__.'/../../foundation/src/ConversationStateMachine.php';
require __DIR__.'/../src/DemoPersistentInbox.php';
require __DIR__.'/../src/DemoAuthorizedInbox.php';

use CustomerAI\SaaS\SaasTenantDirectory;
use CustomerAI\SaaS\DemoStoreConnector;
use CustomerAI\SaaS\DemoProductAnswer;
use CustomerAI\SaaS\DemoPersistentInbox;
use CustomerAI\SaaS\DemoAuthorizedInbox;
$d=new SaasTenantDirectory(
 [
  ['id'=>'company-one','name'=>'Demo First','status'=>'ACTIVE'],
  ['id'=>'company-two','name'=>'Demo Second','status'=>'ACTIVE'],
 ],[
  ['tenant_id'=>'company-one','user_id'=>'owner-one','permissions'=>['knowledge.manage','conversation.read','conversation.write','ai.reply'],'active'=>true],
  ['tenant_id'=>'company-two','user_id'=>'owner-two','permissions'=>['knowledge.manage','conversation.read','conversation.write','ai.reply'],'active'=>true]
 ]);
$c=new DemoStoreConnector($d);
$c->addConnection('company-one','owner-one','conn-one','generic',str_repeat('x',40),1000);
$c->addConnection('company-two','owner-two','conn-two','generic',str_repeat('y',40),1000);
$body = json_encode(['event_id'=>'event-test-01','type'=>'product.upsert','product'=>[
 'id'=>'demo-sku','name'=>'منتج تجريبي','price_minor'=>12345,'currency'=>'SAR','stock'=>5,'version'=>1
]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
$c->receive('conn-one',$body,hash_hmac('sha256','1000.'.$body,str_repeat('x',40)),1000,1000);
$c->receive('conn-two',$body,hash_hmac('sha256','1000.'.$body,str_repeat('y',40)),1000,1000);
$answer=new DemoProductAnswer($c);
$text=$answer->answer('company-one','owner-one','conn-one','demo-sku');
if (!str_contains($text,'123.45') || !str_contains($text,'5') || !str_contains($text,'لا يوجد طلب شراء')) throw new RuntimeException('Product reply mismatch');
echo "PASS signed price becomes clearly labeled answer\n";
$rejected=false;
try {$answer->answer('company-two','owner-two','conn-one','demo-sku');}catch(DomainException $e){$rejected=true;}
if(!$rejected)throw new RuntimeException('Cross-tenant source read succeeded');
echo "PASS other store product blocked\n";
$path=tempnam(sys_get_temp_dir(),'saas-e2e-');
if ($path === false) throw new RuntimeException('Could not create test storage');
try {
 $subs=[
  'company-one'=>['tenant_id'=>'company-one','status'=>'ACTIVE','access_until'=>2000,'features'=>['conversation.read','ai.reply']],
  'company-two'=>['tenant_id'=>'company-two','status'=>'ACTIVE','access_until'=>2000,'features'=>['conversation.read','ai.reply']]
 ];
 $inbox=new DemoAuthorizedInbox($d,new DemoPersistentInbox($path),$subs);
 $inbox->open('company-one','owner-one','chat-one','customer-one',1000);
 $inbox->changeStatus('company-one','owner-one','chat-one',0,'AI_HANDLING',1000);
 $r=$inbox->aiReply('company-one','owner-one','chat-one',1,
    fn(string $tenant,string $conversation)=>$answer->answer($tenant,'owner-one','conn-one','demo-sku'),1000);
 if(count($r['messages'])!==1 || !str_contains($r['messages'][0]['text'],'123.45')) throw new RuntimeException('Catalog to inbox failed');
 echo "PASS product source integrated into demo inbox\n";
 $inbox->changeStatus('company-one','owner-one','chat-one',2,'HUMAN_REQUIRED',1000);
 $rejected=false;
 try {$inbox->aiReply('company-one','owner-one','chat-one',3,fn()=>$answer->answer('company-one','owner-one','conn-one','demo-sku'),1000);}
 catch(DomainException $e){$rejected=true;}
 if(!$rejected)throw new RuntimeException('AI answered after handoff');
 echo "PASS no AI answer after handoff\n";
} finally { @unlink($path); }
echo "TOTAL 4 passed\n";
