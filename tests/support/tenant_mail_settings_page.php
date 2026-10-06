<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function user(): array { return ['id'=>1,'email'=>'admin@example.test']; } } }
namespace App\Tenancy { final class TenantM365SenderAdministration {public static function available(mixed ...$args):bool{return false;}} }
namespace App\Core { final class Database { public static function pdo():\PDO{return new \PDO("sqlite::memory:");} public static function optionalPdo(): ?\PDO { return null; } } }
namespace {
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected(mixed $a,mixed $b):string{return $a===$b?' selected':'';}
function checked(bool $v):string{return $v?' checked':'';}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="fixture">';}
function alert_saved():void{}
function page_start(string $title,string $subtitle):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset)echo '<script src="/'.$asset.'"></script>';
 echo '</head><body class="wc-design-system"><main class="uk-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
}
function page_end():void{
 echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>';
 echo '</body></html>';
}
$tenant=(int)($_GET['tenant']??1);$error='';$fields=['context'=>'fixture','signature'=>'fixture'];
$contexts=[['id'=>0,'name'=>'Grundwert'],['id'=>1,'name'=>'Wenzel Logistics GmbH'],['id'=>2,'name'=>'Zweiter Mandant mit einem langen Unternehmensnamen Österreich und Europa GmbH']];
$target=$contexts[$tenant]??$contexts[1];$values=App\Services\TenantMailConfiguration::DEFAULTS;
foreach(App\Services\TenantMailConfiguration::PROFILE as $key=>$field)$values[$key]=App\Tenancy\TenantMailCatalog::defaults()[$field];
$values['offer_mail_from_name']=$tenant===1?'Wenzel Logistics GmbH':'Beispiel Österreich';$values['offer_mail_from_email']='mail'.$tenant.'@example.test';$values['offer_mail_transport']='microsoft_graph_system';$values['offer_mail_m365_connected_email']='mail'.$tenant.'@example.test';
$values['offer_mail_signature_text']='{company.name}';
$panel=['values'=>$values,'own'=>$tenant===2?[]:$values,'base'=>App\Services\TenantMailConfiguration::DEFAULTS,'credentials'=>$tenant>0&&($_GET['actor']??'')!=='member'];
$mailHeaderLogoChoices=($_GET['logos']??'')==='empty'?[]:[['url'=>'http://127.0.0.1:8768/asset/mail-header-logo?tenant='.$tenant.'&v='.str_repeat('a',64),'label'=>'Logo für Mail – Sehr langer Markenname Österreich und Europa mit zusätzlicher Unternehmensbezeichnung.png'],['url'=>'http://127.0.0.1:8768/asset/mail-header-logo?tenant='.$tenant.'&v='.str_repeat('b',64),'label'=>'Logo dunkel – Alternative.jpg']];
$settingsSnapshot=App\Services\SettingsSnapshot::fromValues($values);
$mailHealth=['problems'=>[],'transport'=>$values['offer_mail_transport'],'smtpHost'=>'','smtpPort'=>'587','smtpEnc'=>'tls'];
$systemMailRedirectUri='https://example.test/system/settings/tenant-operations/oauth/callback';$systemMailPreview='<p>Beispielnachricht für '.e($target['name']).'</p>';$signaturePreview='<p>'.e($target['name']).'</p>';$testReplyTo='admin@example.test';
[$systemMailPreview,$signaturePreview]=App\Services\TenantMailSettingsActions::basePreview($values);
$reminderDiagnostics=[];$recentTests=[['created_at'=>'2026-10-05 12:00:00','to_email'=>'customer@example.test','subject'=>'Synthetischer Test für '.$target['name'],'status'=>'sent','error_message'=>'']];
require dirname(__DIR__,2).'/app/Views/settings/mail.php';
}
