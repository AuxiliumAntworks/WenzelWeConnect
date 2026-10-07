<?php
declare(strict_types=1);
// Existing complete form, synthetic data and locally bundled editor assets only.
require dirname(__DIR__,2).'/vendor/autoload.php';
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function selected($a,$b):string{return $a===$b?' selected':'';}
function checked($value):string{return $value?' checked':'';}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic-only">';}
function page_start($title,$subtitle):void{echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Leads</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div></header>';}
function page_end():void{}
$_ENV['TENANT_LEAD_WORKFLOWS']='0';$empty=($argv[1]??'')==='empty';
$leadId=1;$lead=['subject'=>'Synthetischer Lead mit langem Betreff zur internen Abstimmung','customer_name'=>'Synthetisches Unternehmen für internationale Transporte GmbH'];
$toDefault='alexandra@example.test';$subjectDefault='Interne Abstimmung';$bodyDefault='<p>Hallo,</p><p>bitte den Lead prüfen.</p>';
$senderOptions=$empty?[]:[['id'=>1,'display_name'=>'Synthetisches persönliches Postfach','mailbox_address'=>'alexandra@example.test','mailbox_type'=>'personal','connection_email'=>'alexandra@example.test']];$senderSelected=$senderOptions[0]??null;
$contactRecipients=$empty?[]:[['id'=>1,'name'=>'Alexandra Muster','email'=>'alexandra@example.test'],['id'=>2,'name'=>'Maria Muster mit langem Doppelnamen','email'=>'maria@example.test']];
$docs=$empty?[]:[['id'=>71,'original_name'=>'Synthetische Gesprächsunterlagen.txt','file_size'=>1024]];
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '<script src="/assets/admin/editor-variables.js"></script></head><body class="wc-design-system"><main class="uk-container w-container">';
require dirname(__DIR__,2).'/app/Views/leads/send-internal.php';
echo '</main>';
foreach(['vendor/uikit/uikit.min.js','vendor/uikit/uikit-icons.min.js','vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editorjs-init.js','assets/admin/responsive-admin.js']as$asset)echo '<script src="/'.$asset.'"></script>';
echo '</body></html>';
