<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';
use App\Services\{OfferTransitScaleService as Scale,OfferServiceOptionsService as Options,OfferBlockDataService as Data};
session_name('transitScalePreview');session_start();
$insert->execute([7,'Alternative Laufzeit mit ausführlicher Bezeichnung','transit_time','ltl','["AT"]','25',1]);
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$initialRows=[['label'=>'Anmeldung der Sendung','runtime'=>'Tag A bis 15 Uhr','price'=>'kein Aufpreis','note'=>'Vereinbarung für dieses Angebot'],['label'=>'Abholung in Österreich – auch bei ausführlicher Beschreibung der Ladestelle','runtime'=>'Tag B','price'=>'auf Anfrage','note'=>'Bitte vorher avisieren']];
$serviceOptionsPdo->prepare('UPDATE offer_service_options SET scale_json=? WHERE id=1')->execute([json_encode($initialRows)]);
$serviceOptionsPdo->prepare('UPDATE offer_service_options SET scale_json=? WHERE id=7')->execute([json_encode([['label'=>'Alternative','runtime'=>'48h','price'=>'','note'=>'']])]);
$block=['id'=>11,'offer_id'=>1,'block_id'=>1,'title'=>'Laufzeiten','library_name'=>'Laufzeiten','group_name'=>'Lauf- & Lieferzeiten','group_code'=>'services','block_code'=>'surcharge.transit_time','content'=>'Die Laufzeiten sind wie folgt vereinbart.','edit_status'=>'open'];
$data=$_SESSION['scale_data']??['selected_service_id'=>1,'post_content'=>'Ausleittext bleibt erhalten.'];
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 $data['transit_scale_overrides']=Scale::fromPost($block,$data,$_POST);$data['selected_service_id']=(int)($_POST['selected_service_id']??1);
 $serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=11')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
 $_SESSION['scale_data']=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=11')->fetchColumn(),true);
 header('Location: /?saved=1');exit;
}
$block['data_json']=json_encode($data);$blockData=Data::instanceData($block);
function checked(mixed $value):string{return $value?' checked':'';}
function page_start(...$args):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Staffel – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top">';
 echo '<header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Angebote</div><h1 class="wc-page-header__title">'.e($args[0]).'</h1><p class="wc-page-header__subtitle">'.e($args[1]).'</p></div><div class="wc-page-header__actions">'.($GLOBALS['wenzel_page_header_aside_html']??'').'</div></header>';unset($GLOBALS['wenzel_page_header_aside_html']);
}
function page_end():void{
 foreach(['vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset)echo '<script src="/'.$asset.'"></script>';
 echo '</main></body></html>';
}
function alert_saved():void{if(isset($_GET['saved']))echo '<div role="status">Synthetische Staffel gespeichert.</div>';}
require_once __DIR__.'/../../app/Helpers/admin.php';
$offerId=1;$offerNumberForBlock='TEST-STAFFEL';$blockInstanceId=11;$prevId=10;$nextId=12;$automaticIntroTemplateApplied=0;
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=0;
$editorKind='service_options';$countryOptions=['AT'=>'Österreich'];$positionParts=['Logistik-Leistungen','Laufzeiten'];$textTemplates=[];$globalVariables=[];
$serviceOptionsForm=Options::formData([],'service',$block,$blockData);
require __DIR__.'/../../app/Views/offers/block-edit.php';
