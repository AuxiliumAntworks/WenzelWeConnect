<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/settings_reader_stub.php';
function selected(mixed $a,mixed $b): string{return (string)$a===(string)$b?' selected':'';}
function checked(mixed $value): string{return $value?' checked':'';}
function offer_setting_value(string $key,mixed $default=null): mixed{return $key==='intermodal_rail_router_url'?'https://rail.test/eu':$default;}
function page_start(...$args): void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif}body{padding:20px}main{max-width:1250px;margin:auto}</style></head><body class="wc-design-system"><main class="w-container">'; if (!empty($args[0])) { echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Angebote</div><h1 class="w-page-title wc-page-header__title">'.e($args[0]).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($args[1] ?? '').'</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['wenzel_page_header_aside_html'] ?? '').'</div></header>'; unset($GLOBALS['wenzel_page_header_aside_html']); } }
function page_end(): void{echo '</main></body></html>';}
function alert_saved(): void{}
require_once __DIR__.'/../../app/Helpers/admin.php';
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo=new PDO('sqlite::memory:');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
// Zwischenblatt (Nutzerauftrag 10.11.2026): Bearbeitungsmaske im Angebot und Vorlagen-Reiter der Bausteinverwaltung.
$interleafLibrary=['id'=>55,'code'=>'custom.interleaf.logistik','name'=>'Zwischenblatt Logistik','config_json'=>'{"editor":"interleaf"}','default_content'=>''];
if(($argv[1] ?? '')==='template'){
 $_SESSION=[];$editBlock=$interleafLibrary;
 $templates=[['id'=>11,'name'=>'Jahresofferte','owner_name'=>'Wenzel Logistics','is_active'=>1,'pdf_cover_intro_mode'=>'separate','pdf_interleaf_title_size_pt'=>null],
  ['id'=>12,'name'=>'Tagespreisofferte mit sehr langer Vorlagenbezeichnung für den Umbruch','owner_name'=>'Wenzel Logistics','is_active'=>1,'pdf_cover_intro_mode'=>'inherit','pdf_interleaf_title_size_pt'=>'32.5']];
 foreach($templates as &$template)$template['form']=['context'=>'ctx-'.$template['id'],'signature'=>'sig-'.$template['id']];unset($template);
 $pdfTemplatePanel=['templates'=>$templates,'selected'=>(int)($argv[2] ?? 11),'interleafReady'=>true];
 page_back_action('/system/settings/offers','Zurück zu den Einstellungen');
 page_start('Angebotsbausteine','Zentrale Bausteine');
 require __DIR__.'/../../app/Views/settings/block-pdf-tabs-start.php';
 echo '<p>Grunddaten</p>';
 require __DIR__.'/../../app/Views/settings/block-pdf-tabs-end.php';
 page_end();exit;
}
$offerNumberForBlock='WEL26-00700';$automaticIntroTemplateApplied=0;$offerId=486;$blockInstanceId=7400;$prevId=7399;$nextId=7401;
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=1;
$block=['id'=>7400,'block_id'=>55,'title'=>($argv[1] ?? '')==='block-empty'?'':'Logistik-Leistungen im Überblick mit einer sehr langen Überschrift für den Umbruch','library_name'=>'Zwischenblatt Logistik','group_name'=>'Bedingungen','group_code'=>'terms','block_code'=>'custom.interleaf.logistik','config_json'=>'{"editor":"interleaf"}','content'=>'Auf den folgenden Seiten finden Sie Frachtkosten, Laufzeiten und Zusatzleistungen.','edit_status'=>'open'];
$editorKind=App\Services\OfferBlockEditorRegistry::kind($block);
$blockData=['page_break_mode'=>'before_after','text_align'=>'center','post_content'=>''];
$countryOptions=['AT'=>'Österreich'];$positionParts=['Angebot','Zwischenblatt Logistik'];$textTemplates=[];$globalVariables=[];
require __DIR__.'/../../app/Views/offers/block-edit.php';
