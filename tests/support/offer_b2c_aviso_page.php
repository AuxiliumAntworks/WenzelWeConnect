<?php
declare(strict_types=1);
require __DIR__.'/offer_service_options_fixture.php';
use App\Services\OfferAdditionalTransitService as Transit;
use App\Services\OfferServiceOptionsService as Options;
use App\Services\OfferBlockDataService as Data;
use App\Views\OfferServiceOptionsRenderer as Renderer;
session_name('avisoPreview');
session_start();
foreach ([[7,'Next Day Direct mit besonders langer Leistungsbezeichnung für empfindliche und sperrige Sendungen','transit_time','ltl','["AT"]','25',1],[12,'Fix Day | 12:00 Uhr','transit_time','ltl','["AT"]','0',1]] as $row) $insert->execute($row);
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$block=['id'=>10,'offer_id'=>1,'block_id'=>1,'title'=>'Zusatzleistungen','library_name'=>'Zusatzleistungen','group_name'=>'Zusatzleistungen','group_code'=>'services_additional','block_code'=>'surcharge.additional_services','content'=>'Einleittext bleibt erhalten.','edit_status'=>'complete'];
$insert->execute([30,'Zustellung an Privatempfänger / B2C','additional_service','ltl','["AT"]','25',1]);
$insert->execute([31,'Telefonisches Aviso','additional_service','ltl','["AT"]','10.40',1]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='percent',linked_service_option_id=31,price_note='zzgl. Avisogebühr' WHERE id=30");
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$initial=['service_options_source'=>'offer_snapshot','service_options'=>Options::additionalServicesSnapshotForBlock($block),'post_content'=>'Ausleittext bleibt erhalten.'];
// New catalog entries were created after the offer snapshot.
$insert->execute([20,'Neue Zusatzleistung mit langem Namen für empfindliche, sperrige Waren und zusätzlichen Personalbedarf','additional_service','ltl','["AT"]','12.50',1]);
$insert->execute([21,'Neue Leistung auf Anfrage','additional_service','ltl','[]','0',1]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='on_request' WHERE id=21");
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='percent_freight', minimum_value='25', price_note='nach Vereinbarung', scale_json='[{\"label\":\"Stufe A\",\"runtime\":\"24h\",\"price\":\"12,50 %\",\"note\":\"Test\"}]' WHERE id=20");
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$data=$_SESSION['transit_data']??$initial;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $data['additional_transit_page_break_before']=Transit::pageBreakFromPost($block,$data,$_POST);
    $data['additional_transit_options']=Transit::fromPost($block,$data,$_POST);
    if (isset($_POST['service_title'])) $data['service_options']=Options::optionsFromPost($_POST);
    $stmt=$serviceOptionsPdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=10');$stmt->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
    $_SESSION['transit_data']=json_decode($serviceOptionsPdo->query('SELECT data_json FROM offer_block_instances WHERE id=10')->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
    header('Location: /preview?saved=1'); exit;
}
$block['data_json']=json_encode($data,JSON_THROW_ON_ERROR);
$blockData=Data::effectiveInstanceData($block);
if (isset($_GET['pdf'])) { echo '<h1>Zusatzleistungen</h1>'.Renderer::pdfHtml($block,Options::outputItems($block,$blockData),['AT'=>'Österreich']);return; }
function checked(mixed $value): string{return $value?' checked':'';}
function page_start(...$args): void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Laufzeiten – isolierte Prüfung</title>';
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
$offerId=1;$blockInstanceId=10;$prevId=11;$nextId=0;$automaticIntroTemplateApplied=0;
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=0;
$editorKind='service_options';$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$positionParts=['Logistik-Leistungen','Zusatzleistungen'];$textTemplates=[];$globalVariables=[];
$serviceOptionsForm=Options::formData($blockData['service_options'],'service',$block,$blockData);
if (isset($_GET['empty'])) $serviceOptionsForm['catalogItems']=[];
if (isset($_GET['before'])) unset($serviceOptionsForm['catalogItems']);
require __DIR__.'/../../app/Views/offers/block-edit.php';
