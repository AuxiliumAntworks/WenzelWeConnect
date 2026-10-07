<?php
declare(strict_types=1);
// Complete existing view with synthetic data. No bootstrap, credentials, database or delivery.
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected(mixed $value,mixed $expected):string{return $value===$expected?' selected':'';}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic-only">';}
function page_start(string $title,string $subtitle):void{
    echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Leads</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div></header>';
}
function page_end():void{}
$_ENV['TENANT_LEAD_WORKFLOWS']='0';$_GET=[];
$variant=$argv[1]??'filled';
if(!in_array($variant,['filled','empty','revoked'],true))throw new InvalidArgumentException('Unknown synthetic state');
$empty=$variant==='empty';
$parentLeadId=$empty?0:12;$mailLeadId=$empty?0:31;
$testRecipientEmail='alexandra@example.test';$formError=$variant==='revoked'?'Das Microsoft-Absenderpostfach ist für diesen Benutzer und Mandanten nicht verfügbar oder nicht freigegeben.':'';
$selectedCustomerId=$selectedContactId=$empty?0:1;$selectedOfferId=0;$selectedOfferLabel='';
$selectedCustomerLabel=$empty?'':'Synthetisches Unternehmen für internationale Transporte und Logistik';
$selectedContactLabel=$empty?'':'Alexandra Muster mit langem Doppelnamen · alexandra@example.test';
$ccDefault=$empty?'':'copy@example.test';$bccDefault=$empty?'':'archive@example.test';
$subjectDefault=$empty?'':'Abstimmung der nächsten Schritte zu unserem gemeinsamen Termin';
$bodyDefault=$empty?'':'<p>Sehr geehrte Frau Muster,</p><p>dies ist ausschließlich eine synthetische lokale Formularprüfung.</p><p>Freundliche Grüße</p>';
$senderOptions=[['id'=>1,'display_name'=>'Persönliches synthetisches Postfach','mailbox_address'=>'alexandra@example.test','mailbox_type'=>'personal','connection_email'=>'alexandra@example.test'],['id'=>2,'display_name'=>'Gemeinsames synthetisches Team mit langem Namen','mailbox_address'=>'team@example.test','mailbox_type'=>'shared','connection_email'=>'alexandra@example.test']];
if($variant==='revoked')$senderOptions=[];
$senderSelected=$senderOptions[0]??null;
$draftDocuments=$empty?[]:[['original_name'=>'Synthetische Unterlagen zum gemeinsamen Termin.pdf']];
$signaturePreview='<strong>Alexandra Muster</strong><br>Synthetisches Unternehmen<br><a href="mailto:alexandra@example.test">alexandra@example.test</a>';
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css','assets/admin/editor-variables.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '<script src="/assets/admin/company-picker.js"></script><script src="/assets/admin/editor-variables.js"></script>';
echo '</head><body class="wc-design-system"><main class="uk-container w-container">';
require dirname(__DIR__,2).'/app/Views/leads/send-external.php';
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/assets/admin/responsive-admin.js"></script></body></html>';
