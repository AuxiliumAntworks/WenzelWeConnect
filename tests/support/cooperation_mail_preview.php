<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function page_back_action(string $href,string $label='Zurück'):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">ANGEBOTE</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div>';
    if(isset($GLOBALS['fixture_back']))echo '<div class="wc-page-header__actions w-page-header-aside"><a class="uk-button uk-button-default wc-page-header__back" href="'.e($GLOBALS['fixture_back'][0]).'">'.e($GLOBALS['fixture_back'][1]).'</a></div>';
    echo '</header>';
}
function page_end():void{
    echo '</main>';
    foreach(['vendor/uikit/uikit.min.js','vendor/uikit/uikit-icons.min.js','vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset)echo '<script src="/'.$asset.'"></script>';
    echo '</body></html>';
}
$offerId=12;$agreementId=4;
$mailContext=['agreement'=>['agreement_number'=>'WEL-KV26-00004'],'offer'=>['customer_name'=>'Beispiel Logistik und Transportgesellschaft mit langem Unternehmensnamen GmbH']];
$values=['to_email'=>'kunde@example.invalid','cc_email'=>'','bcc_email'=>'','reply_to_email'=>'beratung@example.invalid','subject'=>'Ihre Kooperationsvereinbarung WEL-KV26-00004','body'=>"Sehr geehrte Damen und Herren,\n\nanbei erhalten Sie die Kooperationsvereinbarung WEL-KV26-00004.\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\nErika Beispiel",'sender_mailbox_id'=>'7'];
$senderOptions=[['id'=>7,'display_name'=>'Erika Beispiel mit langem Namen','mailbox_address'=>'erika.beispiel@example.invalid']];
$fields=['context'=>'synthetic','signature'=>'synthetic'];$error='';$result='';$blocked=false;$ready=true;$history=[];
$mode=$_GET['mode']??'filled';
if($mode==='empty')$values=array_fill_keys(array_keys($values),'');
if($mode==='error'){$error='CC- oder BCC-Adresse ist ungültig.';$values['cc_email']='ungültige Adresse';}
if($mode==='uncertain'){$result='uncertain';$blocked=true;$history=[['created_at'=>'2026-10-16 12:00:00','to_email'=>'kunde@example.invalid','subject'=>$values['subject'],'from_email'=>'erika.beispiel@example.invalid','status'=>'uncertain']];}
if($mode==='long'){$values['subject']=str_repeat('Kooperationsvereinbarung mit unserem Unternehmen ',8);$values['body']=str_repeat($values['body']."\n\n",5);}
echo (new App\Views\ViewRenderer())->render('offers/cooperation-mail',compact('mailContext','offerId','agreementId','values','senderOptions','fields','error','result','blocked','ready','history'));
