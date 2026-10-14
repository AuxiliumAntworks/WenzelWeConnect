<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';
function selected(mixed $a,mixed $b): string{return (string)$a===(string)$b?' selected':'';}
function checked(mixed $value): string{return $value?' checked':'';}
function offer_setting_value(string $key,mixed $default=null): mixed{return $key==='intermodal_rail_router_url'?'https://rail.test/eu':$default;}
function page_start(...$args): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif}body{padding:20px}main{max-width:1250px;margin:auto}</style></head><body class="wc-design-system"><main class="w-container">'; if (!empty($args[0])) { echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Angebote</div><h1 class="w-page-title wc-page-header__title">'.e($args[0]).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($args[1] ?? '').'</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['wenzel_page_header_aside_html'] ?? '').'</div></header>'; unset($GLOBALS['wenzel_page_header_aside_html']); } }
function page_end(): void{echo '<link rel="stylesheet" href="/assets/admin/editor-variables.css">'; foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset) echo '<script src="/'.$asset.'"></script>'; echo '</main></body></html>';}
function alert_saved(): void{}
require_once __DIR__.'/../../app/Helpers/admin.php';
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);

$automaticIntroTemplateApplied=0;$offerId=1;$blockInstanceId=2;$prevId=1;$nextId=3;$offerNumberForBlock='TEST-RAHMEN';
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=0;$editorKind='free_text';
$block=['id'=>2,'block_id'=>1,'title'=>'Rahmenvereinbarungen','library_name'=>'Rahmenvereinbarungen','group_name'=>'Bedingungen & Hinweise','group_code'=>'terms','block_code'=>'custom.text.rahmenvereinbarungen','content'=>($_GET['empty']??'')==='1'?'':json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Ergänzende Vereinbarung für <b>{customer.name}</b>: Österreich – Übergabe nach Abstimmung.']],['type'=>'paragraph','data'=>['text'=>str_repeat('Lange Vereinbarung mit vollständig erhaltenem Inhalt. ',15)]]]],JSON_UNESCAPED_UNICODE),'edit_status'=>'open'];
$block['block_code']='intro.signature';$block['title']=$block['library_name']='Einleitung';$offerBlockContext=['cover_intro_mode'=>$_GET['mode']??'separate'];
$blockData=['editor'=>'free_text','text_align'=>'left','post_content'=>''];$positionParts=['Allgemein / Sonstige Bausteine'];$textTemplates=[];$globalVariables=[];
require __DIR__.'/../../app/Views/offers/block-edit.php';
