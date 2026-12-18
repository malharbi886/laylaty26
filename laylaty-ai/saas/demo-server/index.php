<?php
declare(strict_types=1);
/**
 * LOCAL DEMO ONLY. Merchant and administrator roles are deliberately selectable
 * without authentication. NEVER expose this endpoint to a network.
 */
// Any forwarding header means a proxy may sit in front of us: REMOTE_ADDR would
// then be the proxy's loopback address, so refuse instead of trusting it.
$proxyHeaders = ['HTTP_X_FORWARDED_FOR','HTTP_X_REAL_IP','HTTP_FORWARDED','HTTP_X_FORWARDED_HOST',
    'HTTP_X_FORWARDED_PROTO','HTTP_CLIENT_IP','HTTP_X_CLIENT_IP','HTTP_TRUE_CLIENT_IP','HTTP_CF_CONNECTING_IP'];
$proxied = false;
foreach ($proxyHeaders as $proxyHeader) {
    if (isset($_SERVER[$proxyHeader])) { $proxied = true; break; }
}
// LAYLATY_LOCAL_DEMO=1 is the explicit opt-in demo-mode flag; without it nothing runs.
if (getenv('LAYLATY_LOCAL_DEMO') !== '1'
    || $proxied
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)
    || !preg_match('/^(?:localhost|127\\.0\\.0\\.1|\\[::1\\])(?::[0-9]{1,5})?$/D', $_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(403);
    exit('Local demo only');
}
$nonce = bin2hex(random_bytes(16)); // fresh per request
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'nonce-{$nonce}'; script-src 'nonce-{$nonce}'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Strict','secure'=>false]);
session_start();
require_once dirname(__DIR__).'/src/DemoLaylatyMerchantOnboarding.php';
require_once dirname(__DIR__).'/src/DemoPersistentMerchantApplications.php';

use CustomerAI\SaaS\DemoLaylatyMerchantOnboarding;
use CustomerAI\SaaS\DemoPersistentMerchantApplications;

$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
// Separate random per-session token required to enter the synthetic admin role.
$adminSwitchToken = $_SESSION['demo_admin_token'] ??= bin2hex(random_bytes(32));
$role = $_SESSION['demo_role'] ?? 'merchant';
$actor = $role === 'admin' ? 'sample-admin' : 'sample-merchant';
$storageDir = getenv('LAYLATY_DEMO_STORAGE_DIR') ?: sys_get_temp_dir();
if (!is_dir($storageDir) || !is_writable($storageDir)) {
    http_response_code(500);exit('Demo storage directory is unavailable');
}
$storagePath = rtrim($storageDir, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'laylaty-merchant-demo-local.json';
$store = new DemoPersistentMerchantApplications($storagePath, ['sample-admin']);
$services = DemoLaylatyMerchantOnboarding::SERVICES;
function h(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function go():never {header('Location: /',true,303);exit;}
function issueId():string {return 'request-'.bin2hex(random_bytes(12));}
function pickVersion(mixed $value):int {
    if (!is_string($value) || !preg_match('/^(?:0|[1-9][0-9]{0,12})$/D',$value)) {
        throw new InvalidArgumentException('Invalid version');
    }
    return (int)$value;
}
if (($_SERVER['REQUEST_METHOD'] ?? '')==='POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) throw new DomainException('CSRF rejected');
        $action = $_POST['action'] ?? null;
        if ($action === 'switch-role') {
            $requested = $_POST['role'] ?? '';
            if (!in_array($requested,['merchant','admin'],true)) throw new DomainException('Invalid role');
            if ($requested === 'admin' && (getenv('LAYLATY_LOCAL_DEMO') !== '1'
                || !hash_equals($adminSwitchToken, (string)($_POST['admin_token'] ?? '')))) {
                throw new DomainException('Admin demo role denied');
            }
            $_SESSION['demo_role']=$requested;
        } elseif ($action === 'submit' && $role === 'merchant') {
            $name=(string)($_POST['business'] ?? '');
            $selected=$_POST['services'] ?? [];
            if (!is_array($selected) || !array_is_list($selected)) throw new InvalidArgumentException('Invalid services');
            $store->submit(issueId(),'sample-merchant',$name,$selected);
        } elseif ($action === 'review' && $role === 'admin') {
            if (!in_array($_POST['decision'] ?? '',['approve','reject'],true)) throw new DomainException('Invalid decision');
            $store->review((string)($_POST['id'] ?? ''),'sample-admin',($_POST['decision'] === 'approve'),pickVersion($_POST['version'] ?? null));
        } elseif ($action === 'activate' && $role === 'admin') {
            $store->activate((string)($_POST['id'] ?? ''),'sample-admin',(string)($_POST['service'] ?? ''),pickVersion($_POST['version'] ?? null));
        } else {
            throw new DomainException('Forbidden action');
        }
        $_SESSION['flash']='تم تنفيذ الإجراء التجريبي بنجاح.';
    } catch (Throwable $e) {
        // Details stay in the server log; the browser gets a generic message.
        error_log('laylaty demo action rejected: '.get_class($e).': '.$e->getMessage());
        $_SESSION['flash']='لم يُنفذ الإجراء. تحقق من البيانات وحاول مرة أخرى.';
    }
    go();
}
$flash=$_SESSION['flash']??null;unset($_SESSION['flash']);
$items = $role==='admin' ? $store->listForAdmin('sample-admin') : [];
$merchantItems = $role==='merchant' ? $store->listForMerchant('sample-merchant') : [];
$activeMerchant = array_filter($merchantItems,fn(array $a)=>in_array($a['status'],['PENDING','APPROVED'],true));
/*
 * Render the existing approved branded four-step preview as the merchant's
 * actual LOCAL demo entry screen. Its documents and personal-detail fields
 * are deliberately not transmitted or saved (only business name and services).
 * This branch is unreachable for real admin users and active applications.
 */
if ($role==='merchant' && !$activeMerchant && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    $html=file_get_contents(dirname(__DIR__).'/demo/laylaty-merchant-join.html');
    if (!is_string($html)) {http_response_code(500);exit('Demo form unavailable');}
    $formTag='<form id="application" novalidate>';
    $secureTag='<form id="application" novalidate method="post" action="/" data-demo-server="yes">'
        .'<input type="hidden" name="csrf" value="'.h($csrf).'">'
        .'<input type="hidden" name="action" value="submit">';
    if (!str_contains($html,$formTag)) {http_response_code(500);exit('Demo form incompatible');}
    $html=str_replace($formTag,$secureTag,$html);
    $html=str_replace('<style>','<style nonce="'.h($nonce).'">',$html);
    $html=str_replace('<script>','<script nonce="'.h($nonce).'">',$html);
    $html=str_replace('نسخة تفاعلية للمعاينة فقط:', 'نسخة متصلة بخادم تجريبي محلي فقط:', $html);
    $html=str_replace('لا يتصل هذا النموذج بقاعدة بيانات ليلتي، ولا يرفع المستندات، ولا ينشئ طلبًا حقيقيًا. زر الإرسال الأخير يعرض تأكيد معاينة فقط.',
      'يُحفظ اسم المتجر والخدمات المختارة فقط داخل ملف تجريبي على جهازك. لا تُرفع المستندات ولا تُخزَّن بيانات التواصل، ولا يُرسَل شيء إلى منصة ليلتي الفعلية.', $html);
    $html=str_replace('معاينة إرسال الطلب','إرسال الطلب التجريبي المحلي',$html);
    if ($flash) {
        $notification='<p role="status" style="color:#681B3B;font-weight:700;border:1px solid #B58A4C;padding:12px;border-radius:12px">'.h($flash).'</p>';
        $html=str_replace('<form id="application"', $notification.'<form id="application"', $html);
    }
    echo $html;
    exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ليلتي | تجربة التسجيل وموافقة الإدارة</title>
<style nonce="<?=h($nonce)?>">
:root{font-family:Tahoma,Arial,sans-serif;color:#30252b;background:#faf7f8}*{box-sizing:border-box}body{margin:0}
header{padding:23px 5%;background:#681B3B;color:white;display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:center}
header strong{font-size:27px}main{max-width:1100px;margin:25px auto;padding:0 18px}.panel{background:white;border:1px solid #eddee5;border-radius:16px;padding:25px;margin-bottom:18px}
h1,h2{color:#681B3B}h1{font-size:24px}h2{font-size:19px}.muted{color:#796d73;line-height:1.9}
.notice{background:#fff5e8;border:1px solid #ead4af;padding:14px;border-radius:10px;line-height:1.8}
.services{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:18px 0}.service{display:flex;align-items:center;gap:10px;padding:17px;border:1px solid #ebdce3;border-radius:10px}.service:has(input:checked){border-color:#681B3B;background:#fdf1f5}
input[type=checkbox]{accent-color:#681B3B;width:21px;height:21px}input[type=text]{width:100%;padding:12px;margin:9px 0;border:1px solid #d7c6ce;border-radius:9px}
button{background:#681B3B;border:1px solid #681B3B;border-radius:9px;padding:10px 17px;color:white;font:inherit;cursor:pointer}
button.alt{background:white;color:#681B3B}.actions{display:flex;flex-wrap:wrap;gap:9px;margin:12px 0}
.item{border:1px solid #eadddf;border-radius:12px;padding:16px;margin-top:12px}
.chip{display:inline-block;background:#fbecf0;border-radius:18px;color:#681B3B;padding:4px 10px;margin:4px;font-size:13px}.flash{font-weight:700;color:#681B3B}
@media(max-width:600px){.services{grid-template-columns:1fr}}
</style></head><body>
<header><strong>ليلتي | MY NIGHT</strong><span>تجربة محلية — ليست منصة حية</span></header>
<main>
<section class="panel"><h1>اختبار دورة انضمام التاجر</h1>
<p class="notice">هذا نموذج تجريبي محلي. يمكنك تبديل الدور بين «تاجر تجريبي» و«إدارة تجريبية» لاختبار الإجراءات فقط؛ لا توجد مصادقة حقيقية أو رفع مستندات أو اشتراكات مدفوعة، ويجب عدم نشره على الإنترنت.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="switch-role">
<input type="hidden" name="admin_token" value="<?=h($adminSwitchToken)?>">
<div class="actions">
<button name="role" value="merchant" class="<?=$role==='merchant'?'':'alt'?>">التاجر التجريبي</button>
<button name="role" value="admin" class="<?=$role==='admin'?'':'alt'?>">إدارة ليلتي التجريبية</button>
</div>
</form>
<?php if($flash):?><p class="flash" role="status"><?=h($flash)?></p><?php endif;?>
</section>
<?php if($role==='merchant'):?>
<section class="panel"><h2>طلب الانضمام كتاجر</h2>
<p class="muted">اختر خدمة واحدة أو أكثر قبل تقديم الطلب. تراجع الإدارة الطلب، ثم تُفعّل كل خدمة مختارة بشكل منفصل.</p>
<?php if(!$activeMerchant):?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<input type="hidden" name="action" value="submit">
<label for="business"><b>اسم المتجر التجريبي</b></label>
<input id="business" name="business" type="text" required maxlength="200" placeholder="اسم المنشأة">
<div class="services">
<?php foreach($services as $code=>$label):?>
<label class="service"><input type="checkbox" name="services[]" value="<?=h($code)?>"><strong><?=h($label)?></strong></label>
<?php endforeach;?>
</div><button type="submit">إرسال طلب انضمام تجريبي</button></form>
<?php else:?><p>لديك طلب قائم بانتظار الإجراءات الإدارية.</p><?php endif;?>
</section>
<section class="panel"><h2>طلباتي التجريبية</h2>
<?php if(!$merchantItems):?><p class="muted">لا توجد طلبات حتى الآن.</p><?php endif;?>
<?php foreach($merchantItems as $item):?>
<div class="item"><b><?=h($item['business_name'])?></b> — <?=h($item['status'])?>
<div><?php foreach($item['services'] as $code=>$status):?><span class="chip"><?=h($services[$code]??$code)?>: <?=h($status)?></span><?php endforeach;?></div>
<small>الإصدار <?=h($item['version'])?></small></div>
<?php endforeach;?>
</section>
<?php else:?>
<section class="panel"><h2>مراجعة طلبات التجار</h2>
<?php if(!$items):?><p class="muted">لا توجد طلبات.</p><?php endif;?>
<?php foreach($items as $item):?>
<div class="item"><h2><?=h($item['business_name'])?></h2>
<p class="muted">الحالة: <?=h($item['status'])?> — رقم الطلب: <?=h($item['id'])?> — الإصدار: <?=h($item['version'])?></p>
<div><?php foreach($item['services'] as $code=>$state):?><span class="chip"><?=h($services[$code]??$code)?>: <?=h($state)?></span><?php endforeach;?></div>
<?php if($item['status']==='PENDING'):?>
<form method="post" class="actions">
<input type="hidden" name="csrf" value="<?=h($csrf)?>">
<input type="hidden" name="action" value="review"><input type="hidden" name="id" value="<?=h($item['id'])?>">
<input type="hidden" name="version" value="<?=h($item['version'])?>">
<button type="submit" name="decision" value="approve">موافقة تجريبية</button>
<button type="submit" name="decision" value="reject" class="alt">رفض تجريبي</button>
</form>
<?php elseif($item['status']==='APPROVED'):?>
<div class="actions">
<?php foreach($item['services'] as $code=>$state):if($state!=='SELECTED')continue;?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?=h($item['id'])?>">
<input type="hidden" name="version" value="<?=h($item['version'])?>">
<input type="hidden" name="service" value="<?=h($code)?>">
<button type="submit">تفعيل تجريبي: <?=h($services[$code]??$code)?></button></form>
<?php endforeach;?>
</div>
<?php endif;?>
</div>
<?php endforeach;?>
</section>
<?php endif;?>
</main></body></html>
