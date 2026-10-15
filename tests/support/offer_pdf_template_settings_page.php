<?php
declare(strict_types=1);
// Synthetic full library: real data service, view, editor assets and shared header.
require __DIR__.'/offer_block_catalog_category_bootstrap.php';
if (PHP_SAPI === 'cli') parse_str((string)(getenv('QUERY_STRING') ?: ''), $_GET);
$fixturePdo = categoryCatalogPdo();
$fixturePdo->exec("INSERT INTO offer_block_groups VALUES(5,'intro','Einleitung','',5,1),(6,'cover','Deckblatt','',6,1)");
categoryTestBlock($fixturePdo,['id'=>2,'code'=>'intro.signature','group_code'=>'intro','name'=>'Einleitung','default_content'=>isset($_GET['empty'])?'':'Guten Tag {customer.name}, wir freuen uns auf die Zusammenarbeit.','default_title'=>'Einleitung']);
categoryTestBlock($fixturePdo,['id'=>1,'code'=>'cover.customer','group_code'=>'cover','name'=>'Deckblatt']);
$_GET['edit'] = isset($_GET['cover']) ? 1 : 2;
$data = (new App\Services\OfferBlockCatalogDataService())->load($fixturePdo);
if (!isset($pdfTemplatePanel)) {
    $templates=[['id'=>11,'name'=>'Jahresofferte','owner_name'=>'Muster Logistics GmbH','is_active'=>1,'pdf_cover_intro_mode'=>'separate','pdf_intro_content'=>'Jahrestext für {customer.name}','form'=>['context'=>'fixture','signature'=>'fixture']],['id'=>12,'name'=>'Tagespreisofferte','owner_name'=>'Muster Logistics GmbH','is_active'=>1,'pdf_cover_intro_mode'=>null,'pdf_intro_content'=>'Tagestext für {customer.name}','form'=>['context'=>'fixture','signature'=>'fixture']]];
    if(isset($_GET['long']))$templates[0]['name']='Jahresofferte für europaweite Transport- und Logistikdienstleistungen mit ausführlicher Vorlagenbezeichnung';
    if(isset($_GET['error']))$templates[0]['error']='Die PDF-Vorlage wurde inzwischen geändert. Bitte den aktuellen Stand neu laden.';
    $pdfTemplatePanel=['templates'=>$templates,'selected'=>(int)($_GET['pdf_template']??0),'introReady'=>true,'introContentReady'=>true];
}
$data += ['pdfTemplatePanel'=>isset($_GET['baseline'])?[]:$pdfTemplatePanel,'blocksSupportDeletion'=>true,'matrixOptions'=>[],'freightMatrixEditorReady'=>false,'serviceOptionsForm'=>[]];
$html=(new App\Views\ViewRenderer())->render('settings/blocks',$data);
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bausteinverwaltung – isolierte Prüfung</title>';
foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
$title='Angebotsbausteine';$subtitle='Zentrale Bausteine für Deckblatt, Einleitung, Frachtkosten, Zuschläge und Bedingungen.';$compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
$headerAsideHtml=App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back']);
$layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
echo preg_replace('~^<main><h1>.*?</h1>|</main>$~s','',$html);
foreach(['vendor/uikit/uikit.min.js','vendor/uikit/uikit-icons.min.js','vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset) echo '<script src="/'.$asset.'"></script>';
echo '</main></body></html>';
