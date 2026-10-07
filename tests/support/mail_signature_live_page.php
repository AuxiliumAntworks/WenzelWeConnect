<?php
require __DIR__.'/mail_signature_live_bootstrap.php';
$_SESSION['_csrf']='fixture';
function checked(bool $v):string{return $v?' checked':'';}
function alert_saved():void{}
function page_start(string $title,string $subtitle):void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Lokale Logo-Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $a)echo '<script src="/'.$a.'"></script>';
 echo '</head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>';
}
function page_end():void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$GLOBALS['mail_settings']['app_base_url']='http://127.0.0.1:'.(int)($_SERVER['SERVER_PORT'] ?? 8936);
if(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)==='/system/settings/mail/signature-preview'){echo (new \App\Http\Controller\MailSignaturePreviewController())->preview();return;}
if(parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)==='/asset/mail-logo') {(new \App\Http\Controller\BrandAssetController())->mailLogo();}
$tenant=(int)($_GET['tenant']??11);$width=(int)($_GET['width']??100);$error='';$fields=App\Tenancy\PermissionFormContext::sign(['actor'=>1,'type'=>'mail_configuration','tenant'=>$tenant],'synthetic-preview-key');
$contexts=[['id'=>11,'name'=>'Alpha Transport und Logistik Österreich GmbH'],['id'=>22,'name'=>'Beta ohne Logo']];$target=$contexts[$tenant===22?1:0];
$values=App\Services\TenantMailConfiguration::DEFAULTS;
foreach(App\Services\TenantMailConfiguration::PROFILE as $key=>$field)$values[$key]=App\Tenancy\TenantMailCatalog::defaults()[$field];
$values['offer_mail_from_name']=$target['name'];
$values['offer_mail_signature_text']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{company.name}</b>']],['type'=>'paragraph','data'=>['text'=>'Musterstraße 100 | 1010 Wien | Österreich<br>{company.logo_url:'.$width.'}']]]]);
if (isset($_GET['links'])) $values['offer_mail_signature_text']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{user.name}</b><br>{company.name}<br><a href="tel:{user.mobile}">{user.mobile.cl}</a><br>Festnetz: <a href="tel:{user.phone}">{user.phone.cl}</a><br><a href="mailto:{user.email}">{user.email}</a><br>{company.logo_url:100}']]]]);
$GLOBALS['mail_settings']['offer_mail_signature_text']=$values['offer_mail_signature_text'];
$panel=['values'=>$values,'own'=>$values,'base'=>$baseValues,'credentials'=>false];
$settingsSnapshot=App\Services\SettingsSnapshot::fromValues($values);
$mailHealth=['problems'=>[],'transport'=>'disabled','smtpHost'=>'','smtpPort'=>'587','smtpEnc'=>'tls'];
$systemMailRedirectUri='https://example.test/callback';$systemMailPreview='<p>Synthetische Beispielmail</p>';
$signaturePreview=App\Services\MailSignatureService::html(['tenant_id'=>$tenant], App\Auth\Auth::user());
$reminderDiagnostics=[];$recentTests=[];$testReplyTo='';
require dirname(__DIR__,2).'/app/Views/settings/mail.php';
