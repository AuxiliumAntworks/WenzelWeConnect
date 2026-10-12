<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';
use App\Services\FtlPriceListService as Ftl;
use App\Services\OfferBlockDataService as Data;
session_name('ftlPriceListPreview');session_start();
$countryOptions=['RS'=>'Serbien','SI'=>'Slowenien','DE'=>'Deutschland','HU'=>'Ungarn','AT'=>'Österreich'];
$block=['id'=>10,'offer_id'=>1,'block_id'=>0,'title'=>'FTL-Preisliste','library_name'=>'FTL-Preisliste','group_name'=>'Frachtkosten','group_code'=>'freight_costs','block_code'=>'freight.ftl_price_list','content'=>'Einleittext','edit_status'=>'open','updated_at'=>'2026-10-08 12:00:00','is_enabled'=>1];
$data=$_SESSION['ftl_data']??['editor'=>'ftl_price_list','ftl_price_list'=>Ftl::normalize([]),'post_content'=>''];
if(isset($_GET['fresh']))$data=['editor'=>'ftl_price_list','ftl_price_list'=>Ftl::normalize([]),'post_content'=>''];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 try{
  $data['ftl_price_list']=Ftl::fromPost($_POST,$data['ftl_price_list'],$countryOptions);
  $data['post_content']=(string)($_POST['post_content']??'');
  $stmt=$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10');$stmt->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
  $_SESSION['ftl_data']=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
  header('Location: /preview?saved=1');exit;
 }catch(App\Services\FtlPriceListValidationException $e){$ftlPriceListError=$e->getMessage();http_response_code(422);$data['ftl_price_list']=['loading_place'=>(string)($_POST['ftl_loading_place']??''),'source'=>(string)($_POST['ftl_price_source']??''),'rows'=>[]];}
}
$block['data_json']=json_encode($data,JSON_THROW_ON_ERROR);
$blockData=Data::instanceData($block);
if(isset($_GET['pdf'])){echo App\Views\FtlPriceListRenderer::html($blockData['ftl_price_list']);return;}
function checked(mixed $value): string{return $value?' checked':'';}
function page_start(...$args): void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>FTL-Preisliste – isolierte Prüfung</title>';
 foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top">';
 echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Angebote</div><h1 class="wc-page-header__title">Baustein bearbeiten</h1><p class="wc-page-header__subtitle">Synthetisches Angebot</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['wenzel_page_header_aside_html']??'').'</div></header>';
 unset($GLOBALS['wenzel_page_header_aside_html']);
}
function page_end(): void {
 foreach (['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset) echo '<script src="/'.$asset.'"></script>';
 echo '</main></body></html>';
}
function alert_saved(): void {if(isset($_GET['saved']))echo '<div role="status">Synthetische Daten gespeichert.</div>';}

require_once __DIR__.'/../../app/Helpers/admin.php';
$offerId=1;$blockInstanceId=10;$prevId=0;$nextId=0;$automaticIntroTemplateApplied=0;
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=0;
$editorKind='ftl_price_list';$positionParts=['Logistik-Leistungen','FTL-Preisliste'];$textTemplates=[];$globalVariables=[];
require __DIR__.'/../../app/Views/offers/block-edit.php';
