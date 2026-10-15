<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="fixture-token">';}
$mode=PHP_SAPI==='cli'?($argv[1]??'tenant'):($_GET['mode']??'tenant');
$editBlock=['id'=>81,'code'=>'intro.signature','block_code'=>'intro.signature','group_code'=>'intro','block_type'=>'intro_text'];
$cooperationIntroTemplateForEdit='Wenzels bisheriger Text {offer_number}';
if($mode!=='legacy'){
    $tenantCooperationIntroMode=true;
    $tenantCooperationIntroContexts=[['tenant_id'=>1,'name'=>'Wenzel Logistics GmbH'],['tenant_id'=>2,'name'=>'GlobalMind mit einem langen Mandantennamen']];
    $tenantCooperationIntroPanel=['tenant_id'=>$mode==='second'?2:1,'template'=>$mode==='long'?str_repeat('Einleitung mit langer Testzeile und {offer_number}. ',12):'Wenzels bisheriger Text {offer_number}','source'=>$mode==='pending'?'wenzel_pending':'tenant','version'=>str_repeat('a',64)];
    $tenantCooperationIntroError=$mode==='conflict'?'Die KV-Einleitung wurde inzwischen geändert. Bitte neu laden.':'';
}
$source=file_get_contents(dirname(__DIR__,2).'/app/Views/settings/blocks.php');
$start=strrpos($source,'        if (\\App\\Services\\OfferPdfDocumentService::isIntroBlock($editBlock)) {');
$end=strpos($source,'        echo \'<div class="uk-width-1-1"><label>Ausleitender Standardtext',$start);
if($start===false||$end===false)throw new RuntimeException('KV-Einleitungsfeld wurde verschoben.');
ob_start();eval(substr($source,$start,$end-$start));$field=(string)ob_get_clean();
$formStart=strpos($source,'        if (!empty($tenantCooperationIntroMode) && !empty($tenantCooperationIntroPanel) && \\App\\Services\\OfferPdfDocumentService::isIntroBlock($editBlock)) {');
$formEnd=$formStart===false?false:strpos($source,"        }\n",$formStart);
if($formStart===false||$formEnd===false)throw new RuntimeException('Separates KV-Einleitungsformular wurde verschoben.');
ob_start();eval(substr($source,$formStart,$formEnd+10-$formStart));$separateForm=(string)ob_get_clean();
if(PHP_SAPI==='cli'){echo $field.$separateForm;exit;}
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KV-Einleitung · isolierte Prüfung</title>';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top"><div class="w-page-hero"><h1>Angebotsbausteine</h1><p>Zentrale Bausteine für Einleitung und weitere Inhalte.</p></div><form class="w-form-panel"><div class="w-form-section"><h2 class="w-section-title">Text-Standard</h2><div class="uk-grid-small" uk-grid>'.$field.'</div></div></form>'.$separateForm.'</main></body></html>';
