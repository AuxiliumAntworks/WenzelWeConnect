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
$terminals=[];foreach([[1,'Güterterminal Süd',48,14],[2,'Terminal Mitte',48.1,14.1],[3,'Terminal Nord',48.2,14.2]] as [$id,$name,$lat,$lng])$terminals[]=['id'=>$id,'name'=>$name,'street'=>'Gleisstraße 1','zip'=>'1000','city'=>'Ort','country_code'=>'AT','latitude'=>$lat,'longitude'=>$lng,'notes'=>'','is_active'=>1];
$stations=array_map(fn($t)=>App\Services\IntermodalOfferService::stationFromTerminal($t,'road_to_rail'),$terminals);
$coordsA=[[48,14],[48.04,14.02],[48.1,14.1]];$coordsB=[[48.1,14.1],[48.13,14.18],[48.2,14.2]];
function denseRailFixture(array $points): array { $out=[];for($i=0;$i<count($points)-1;$i++){for($step=0;$step<20;$step++){$t=$step/20;$out[]=[(float)($points[$i][0]+($points[$i+1][0]-$points[$i][0])*$t),(float)($points[$i][1]+($points[$i+1][1]-$points[$i][1])*$t)];}}$out[]=$points[count($points)-1];return json_decode(json_encode($out),true); }
$coordsA=denseRailFixture($coordsA);$coordsB=denseRailFixture($coordsB);

$snapshot=['id'=>1,'name'=>'Süd → Nord','revision'=>1,'terminals'=>$stations,'segments'=>[['id'=>1,'name'=>'Süd','revision'=>1,'coords'=>$coordsA],['id'=>2,'name'=>'Nord','revision'=>1,'coords'=>$coordsB]]];
$data=App\Services\IntermodalOfferService::emptyData();$data['rail_connection']=$snapshot;
$data['stops']['road_to_rail']=$stations[0];$data['stops']['rail_to_road']=$stations[2];
$data['stops']['pickup']=array_replace($data['stops']['pickup'],['name'=>'Ladestelle Österreich','street'=>'Straße 1','city'=>'Ort','latitude'=>'47.9','longitude'=>'13.9']);
$data['stops']['delivery']=array_replace($data['stops']['delivery'],['name'=>'Kunde Nord','street'=>'Straße 2','city'=>'Ort','latitude'=>'48.3','longitude'=>'14.3']);
$customerAddresses=[
 ['name'=>'Müller & Söhne <Logistik>','street'=>'Übergabe-Straße 42','zip'=>'01234','city'=>'Düsseldorf','country'=>'DE','label'=>'Müller & Söhne · Hauptadresse','type_label'=>'Hauptadresse','email'=>'not-for-the-form@example.test'],
 ['name'=>'Niederlassung Süd','street'=>'Hafenstraße 9','zip'=>'','city'=>'Beograd','country'=>'RS','label'=>'Niederlassung Süd','type_label'=>'Niederlassung'],
];
$pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT,is_active INTEGER)');
// Intermodal-Lademittel (Kategorie rail_intermodal) für die erweiterte Relation (05.11.2026).
$pdo->exec('CREATE TABLE freight_pallet_types (id INTEGER PRIMARY KEY,code TEXT,name TEXT,short_label TEXT,description TEXT,category_codes_json TEXT,is_active INTEGER,sort_order INTEGER)');
$pdo->exec("INSERT INTO freight_pallet_types (code,name,short_label,description,category_codes_json,is_active,sort_order) VALUES ('IM_SATTEL','Sattelauflieger kranbar','','','[\"rail_intermodal\"]',1,10),('IM_C45','Container 45 Fuß','','','[\"rail_intermodal\"]',1,20)");
$intermodalEquipment=App\Services\LoadEquipmentCatalogService::optionsForCategory($pdo,'rail_intermodal');
$insert=$pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES (?,?,?,?,?,?,?)');
foreach($terminals as $terminal)$insert->execute([$terminal['id'],$terminal['name'],$terminal['street'],$terminal['zip'],$terminal['city'],$terminal['country_code'],1]);
if(($argv[1] ?? '')==='save'){
 parse_str(stream_get_contents(STDIN),$post);$data=(new App\Services\IntermodalBlockService())->saveData($pdo,$data,$post,fn()=>['ok'=>true,'lat'=>48.3,'lng'=>14.3]);
 echo json_encode(['data'=>$data,'pdf'=>App\Services\IntermodalRenderer::pdfHtml($data)],JSON_THROW_ON_ERROR);exit;
}
if(in_array(($argv[1] ?? ''),['settings','rail','wien'],true)){
 $segments=[['id'=>1,'name'=>'Süd','from_terminal_id'=>1,'to_terminal_id'=>2,'geometry_json'=>json_encode($coordsA),'source_note'=>'Testdaten','status'=>'verified','is_active'=>1,'revision'=>1],['id'=>2,'name'=>'Nord','from_terminal_id'=>2,'to_terminal_id'=>3,'geometry_json'=>json_encode($coordsB),'source_note'=>'Testdaten','status'=>'functional','is_active'=>1,'revision'=>1]];
 if (($argv[1] ?? '')==='rail') { $actual=App\Services\IntermodalConnectionService::templates()['graz_wels']['path'];$segments[0]['name']='Graz → Wels';$segments[0]['geometry_json']=json_encode($actual);$segments[0]['status']='unreviewed';$segments[0]['source_note']='Korrigierte OSM-Gleisgeometrie'; }
 if (($argv[1] ?? '')==='wien') { $segments[0]['name']='Wels → Wiencont';$segments[0]['geometry_json']=json_encode(App\Services\IntermodalConnectionService::templates()['wels_wien_terminals']['path']);$segments[0]['status']='unreviewed'; }
 $includedServicesReady=true;$includedServices=[['id'=>1,'label'=>'Kranhub','default_quantity'=>'2','is_default'=>true],['id'=>2,'label'=>'Schienenfracht inklusive Terminalhandling und Abstellung bis 48 Stunden','default_quantity'=>'','is_default'=>false]];
 $connections=[['id'=>1,'name'=>'Süd → Nord','segment_ids_json'=>'[1,2]','is_active'=>1]];$segment=$segments[0];$connection=$connections[0];$templates=['fixture_rail'=>['stations'=>['Süd','Mitte']]];$availableConnectionIds=[1];$error='';$post=[];
 require __DIR__.'/../../app/Views/settings/intermodal.php';exit;
}
$connections=[['id'=>1,'name'=>'Süd → Nord','terminals'=>$stations],['id'=>2,'name'=>'Nur Süd → Mitte','terminals'=>array_slice($stations,0,2)]];
if (($argv[1] ?? '')==='alternatives') {
 $connections[]=['id'=>3,'name'=>'Alternative Süd → Nord','terminals'=>[$stations[0],$stations[2]]];
 $connections[]=['id'=>4,'name'=>'Mitte → Nord','terminals'=>array_slice($stations,1)];
}
if (($argv[1] ?? '')==='new-offer') { $data=App\Services\IntermodalOfferService::emptyData(); }
if (in_array(($argv[1] ?? ''), ['block', 'block-text', 'block-empty', 'block-spot', 'block-freight'], true)) {
 $offerNumberForBlock=getenv('TEST_OFFER_NUMBER') !== false ? getenv('TEST_OFFER_NUMBER') : 'WEL26-00642';
 $automaticIntroTemplateApplied=0;$offerId=486;$blockInstanceId=7340;$prevId=7339;$nextId=7341;
 $isFreightBlock=false;$isCoverCustomerBlock=false;$sentEditOverride=false;$offerCustomerIdForBlock=1;
 $editorKind=($argv[1] ?? '')==='block-text'?'free_text':'intermodal_route';
 $block=['id'=>7340,'block_id'=>1,'title'=>'Intermodale Zustellung – Österreich / Niederlassung mit ausführlicher Bezeichnung','library_name'=>'Intermodal','group_name'=>'Transportleistungen','group_code'=>'transport','block_code'=>'intermodal.delivery','content'=>'Einleittext mit Umlauten: Österreich, Straße, Übergabe.','edit_status'=>'open'];
 $blockData=['intermodal'=>$data,'post_content'=>'Ausleittext bleibt erhalten.'];
 $intermodalTerminals=$terminals;$intermodalConnections=$connections;$intermodalIncludedCatalog=[];$intermodalCustomerAddresses=$customerAddresses;$countryOptions=['AT'=>'Österreich','DE'=>'Deutschland','BA'=>'Bosnien und Herzegowina'];
 if (($argv[1] ?? '')==='block-empty') {$blockData['intermodal']=App\Services\IntermodalOfferService::emptyData();$intermodalConnections=[];$intermodalCustomerAddresses=[];}
 if (($argv[1] ?? '')==='block-spot') {
  $editorKind='freight_spot';$block['block_code']='freight.spot';$block['title']='FTL-Test';
  $blockData=['spot_rows'=>[['spot_type'=>'ftl','quantity'=>'1','price'=>'150','loading_unit_label'=>'Planentrailer','sender_stops'=>[['country'=>'AT','zip'=>'8401','city'=>'Kalsdorf','name'=>'Absender']],'recipient_stops'=>[['country'=>'DE','zip'=>'80331','city'=>'München','name'=>'Empfänger']]]]];
  $relationTypes = match ($argv[2] ?? '') {
   'ftl' => ['ftl', 'ftl', 'ftl'],
   'ltl' => ['ltl', 'ltl', 'ltl'],
   'mixed' => ['ltl', 'ltl', 'ftl', 'ftl'],
   'empty' => [],
   default => null,
  };
  if ($relationTypes !== null) {
   $baseRow = $blockData['spot_rows'][0];
   $blockData['spot_rows'] = [];
   foreach ($relationTypes as $index => $type) {
    $row = $baseRow;
    $row['spot_type'] = $type;
    $row['sender_stops'][0]['city'] = 'Start ' . $index;
    $blockData['spot_rows'][] = $row;
   }
  }
  $pdo->exec('CREATE TABLE transport_vehicles (id INTEGER PRIMARY KEY,name TEXT,vehicle_type TEXT,is_active INTEGER)');
  $pdo->exec("INSERT INTO transport_vehicles VALUES (1,'Katalog-Megatrailer','trailer',1)");
  $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER)');
  $pdo->exec("INSERT INTO offer_settings VALUES ('transport_default_ftl_vehicle_id','1',1)");
  $defaultTrailerName=(new App\Services\TransportVehicleService($pdo))->defaultTrailerName();
  $positionParts=[];$loadingUnits=['EUR'=>'Europalette'];$spotDispatcherUsers=[];$selectedSpotDispatcherUserId=0;
  if (($argv[2] ?? '') === 'country-roundtrip') {
   parse_str(stream_get_contents(STDIN), $spotPost);
   if ($spotPost) { $blockData['spot_rows']=App\Services\OfferFreightSpotService::normalizeRows(App\Services\OfferFreightSpotService::rowsFromPost($spotPost,$loadingUnits)); }
  }
  if (($argv[2] ?? '') === 'custom-name') {
   $loadingUnits += ['CUSTOM'=>'Sonderformat', 'SPECIAL_CAT'=>'Sonderformat · 150 × 100 cm'];
   parse_str(stream_get_contents(STDIN), $spotPost);
   $blockData['spot_rows']=$spotPost
    ? App\Services\OfferFreightSpotService::rowsFromPost($spotPost,$loadingUnits)
    : [array_replace($blockData['spot_rows'][0],['spot_type'=>'ltl','quantity'=>'2','loading_unit_code'=>'CUSTOM','loading_unit_label'=>'Sonderformat','loading_unit_custom_name'=>'Transportgestell für Maschinen','dimensions'=>'160 × 100 cm','pallet_height_cm'=>'120','weight_kg'=>'400','price'=>'85'])];
  }
  if (($argv[2] ?? '') === 'ltl-up-to') {
   $loadingUnits['LDM']='Lademeter';
   parse_str(stream_get_contents(STDIN), $spotPost);
   $blockData['spot_rows']=$spotPost
    ? App\Services\OfferFreightSpotService::rowsFromPost($spotPost,$loadingUnits)
    : [array_replace($blockData['spot_rows'][0],['spot_type'=>'ltl','quantity'=>'7','loading_unit_code'=>'LDM','loading_unit_label'=>'Lademeter','price'=>'500','price_up_to_quantity'=>'1'])];
  }
 }
 if (($argv[1] ?? '')==='block-freight') {
  $isFreightBlock=true;$editorKind='table';$block['block_code']='freight.table';$block['title']='Frachtkosten-Tabelle';
  $freightMatrixPicker=['ready'=>true,'country_options'=>['AT'=>'AT'],'selected_country'=>'AT','zone_model_options'=>[1=>'Österreich'],'selected_zone_model'=>1,'pallet_options'=>['EUR'=>'Europalette 120 × 80 cm'],'selected_pallet'=>'EUR','weight_options'=>[1=>'EUP * Österreich · 0–1.000 kg'],'selected_set_id'=>1];$nextId=0;
 }
 $positionParts=['Angebot', 'Transportleistungen'];
 $textTemplates=[];$globalVariables=[];
 $offerPdfOpenAllowed=getenv('WC_FIXTURE_PDF')==='1'; if(getenv('WC_FIXTURE_SAVED')==='1')$_GET['saved']='1';
 require __DIR__.'/../../app/Views/offers/block-edit.php';exit;
}
if (($argv[1] ?? '')==='ftl-reference') { echo App\Services\SpotPriceRequestRenderer::ftlFormHtml(App\Services\IntermodalQuickEntryService::relations($data));exit; }
page_start();echo '<form method="post" action="/save"><div class="uk-grid-small" uk-grid>';
echo App\Services\IntermodalRenderer::formHtml($data,$connections,['AT'=>'Österreich','DE'=>'Deutschland'],[],$customerAddresses,'',$terminals,1,$intermodalEquipment);
echo '</div><button class="uk-button w-primary uk-margin-top" type="submit">Baustein speichern</button></form>';page_end();
