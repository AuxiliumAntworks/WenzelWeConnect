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
$editContext=['agreement'=>['agreement_number'=>'WEL-KV26-00004','original_offer_number'=>'AN26-00020']];
$introText="Sehr geehrte Damen und Herren,\n\nauf Basis des angenommenen Angebots halten wir diese Kooperationsvereinbarung fest.\n\nFreundliche Grüße";
$fields=['context'=>'synthetic','signature'=>'synthetic'];$error='';$blocked=false;
$mode=$_GET['mode']??'filled';
if($mode==='empty')$introText='';
if($mode==='long')$introText=str_repeat($introText."\n\n",8);
if($mode==='error')$error='Bitte einen gültigen Einleitungstext angeben.';
if($mode==='conflict'){$blocked=true;$error='Die Kooperationsvereinbarung wurde inzwischen geändert. Ihr Text bleibt im Formular erhalten.';}
echo (new App\Views\ViewRenderer())->render('offers/cooperation-edit',compact('editContext','offerId','agreementId','introText','fields','error','blocked'));
