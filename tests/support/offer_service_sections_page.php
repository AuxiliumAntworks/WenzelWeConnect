<?php
declare(strict_types=1);
namespace App\Services {
 function redirect(string $url): never { throw new \FilterPreviewRedirect($url); }
 function current_user_id(): int { return 104; }
 final class OfferCompanyService { public static function assertOfferBlocksAllowed(\PDO $pdo,int $id,?array $candidate=null):void {} }
}
namespace {
final class FilterPreviewRedirect extends \RuntimeException {}
require __DIR__.'/offer_service_options_fixture.php';
$p=$serviceOptionsPdo;
$p->query('ALTER TABLE offer_blocks ADD COLUMN group_code TEXT');
$p->query('ALTER TABLE offer_blocks ADD COLUMN default_display_number TEXT');
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach(['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column){if(!in_array($column,$columns,true))$p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');}
$p->exec('CREATE TABLE audit_logs (user_id INT,event_type TEXT,entity_type TEXT,entity_id TEXT,ip_address TEXT,user_agent TEXT,message TEXT,new_data TEXT,created_at TEXT)');

use App\Services\OfferAdditionalTransitService as Transit;
use App\Services\OfferServiceOptionsService as Options;
use App\Services\OfferBlockDataService as Data;
use App\Views\OfferServiceOptionsRenderer as Renderer;
// Simulate migration 463's new rule at the existing relative position.
App\Services\OfferStructureService::rules(true);
$p->exec("INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) SELECT 'road_surcharge','Zuschläge','logistics_container',sort_order+1,1,0,1,NOW(),NOW() FROM offer_structure_rules WHERE area_key='road_additional'");
App\Services\OfferStructureService::rules(true);
session_name('serviceSectionsPreview');
session_start();
foreach ([[7,'Next Day Direct mit besonders langer Leistungsbezeichnung für empfindliche und sperrige Sendungen','transit_time','ltl','["AT"]','25',1],[12,'Fix Day | 12:00 Uhr','transit_time','ltl','["AT"]','0',1]] as $row) $insert->execute($row);
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
$block=['id'=>10,'offer_id'=>1,'block_id'=>1,'title'=>'Zusatzleistungen','library_name'=>'Zusatzleistungen','group_name'=>'Zusatzleistungen','group_code'=>'services_additional','block_code'=>'surcharge.additional_services','content'=>'Einleittext bleibt erhalten.','edit_status'=>'complete'];

$kind=$_GET['kind']??(['11'=>'transit','13'=>'surcharge'][$_POST['id']??$_GET['id']??'']??'additional');
$instanceId=['transit'=>11,'additional'=>10,'surcharge'=>13][$kind];
if($kind==='surcharge')logisticsTestBlock(13,App\Services\OfferServiceSections::SURCHARGE_CODE,[],100,1,7);
$block=array_replace($block,['id'=>$instanceId,'title'=>['transit'=>'Laufzeiten','additional'=>'Zusatzleistungen','surcharge'=>'Zuschläge'][$kind],'block_code'=>['transit'=>'surcharge.transit_time','additional'=>'surcharge.additional_services','surcharge'=>App\Services\OfferServiceSections::SURCHARGE_CODE][$kind]]);
$block['library_name']=$block['title'];$block['group_name']=$block['title'];$block['group_code']=$kind==='transit'?'timetable':($kind==='surcharge'?'surcharges':'services_additional');
$initial=['service_sections_version'=>1,'selected_service_id'=>1,'post_content'=>'Ausleittext bleibt erhalten.'];
// New catalog entries were created after the offer snapshot.
$insert->execute([20,'Neue Zusatzleistung mit langem Namen für empfindliche, sperrige Waren und zusätzlichen Personalbedarf','additional_service','ltl','["AT"]','12.50',1]);
$insert->execute([21,'Neue Leistung auf Anfrage','additional_service','ltl','[]','0',1]);
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='on_request' WHERE id=21");
$serviceOptionsPdo->exec("UPDATE offer_service_options SET price_mode='percent_freight', minimum_value='25', price_note='nach Vereinbarung', scale_json='[{\"label\":\"Stufe A\",\"runtime\":\"24h\",\"price\":\"12,50 %\",\"note\":\"Test\"}]' WHERE id=20");
$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
logisticsTestData(102,['freight_type'=>'piece_goods']);
$p->exec("UPDATE offer_service_options SET category_code='piece_goods',category_codes_json='[\"piece_goods\"]'");
$p->exec("UPDATE offer_service_options SET piece_goods_scope='parcel' WHERE id=20");
$p->exec("UPDATE offer_service_options SET title='Paketversand – Zustellung an Privatempfänger mit telefonischem Aviso' WHERE id=20");
$insert->execute([22,'Paket-Zuschlag für abgelegene Zustellgebiete mit besonders langer Bezeichnung','surcharge','piece_goods','["AT"]','17.89',1]);
$p->exec("UPDATE offer_service_options SET category_codes_json='[\"piece_goods\"]',piece_goods_scope='both' WHERE id=22");
$data=$_SESSION['sections_'.$kind]??$initial;
$block['data_json']=json_encode($data,JSON_THROW_ON_ERROR);
logisticsTestData($instanceId,$data);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 try {(new \App\Services\OfferBlockEditSaveService())->handle($p,1,$instanceId,$block,0);}
 catch (FilterPreviewRedirect) {
  $_SESSION['sections_'.$kind]=json_decode($p->query('SELECT data_json FROM offer_block_instances WHERE id='.$instanceId)->fetchColumn(),true,512,JSON_THROW_ON_ERROR);
  header('Location: /preview?saved=1&kind='.$kind);exit;
 }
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
$offerId=1;$blockInstanceId=$instanceId;$prevId=11;$nextId=0;$automaticIntroTemplateApplied=0;
$isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=0;
$editorKind='service_options';$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland'];$positionParts=['Logistik-Leistungen',$block['title']];$textTemplates=[];$globalVariables=[];
$serviceOptionsForm=Options::formData($blockData['service_options'] ?? [],'service',$block,$blockData);
if (isset($_GET['empty'])) $serviceOptionsForm['catalogItems']=[];
if (isset($_GET['before'])) unset($serviceOptionsForm['catalogItems']);
require __DIR__.'/../../app/Views/offers/block-edit.php';

}
