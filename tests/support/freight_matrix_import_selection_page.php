<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['wenzel_page_header_aside_html']??'').'</div></header>';
 unset($GLOBALS['wenzel_page_header_aside_html']);
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
require dirname(__DIR__,2).'/app/Helpers/admin.php';
$setId=1;
$viewRoot=getenv('MATRIX_VIEW_BASELINE')?:dirname(__DIR__,2);
$_POST=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
if($_POST){
 try{
  $basis=App\Services\FreightMatrixImportSelection::fromRequest($_POST);
  $preview=App\Services\FreightMatrixImportSelection::validate($_POST['matrix_import_text']??'', $basis);
  $preview['country_code']='AT';$preview['metadata']['lm']=$basis==='PP'?'Paket':'Palette';
  $importSenderLocation=$_POST['matrix_import_sender_location']??'';
  $zoneModelPayload=App\Services\ZoneModelService::payloadFromValidation($preview,$importSenderLocation);
  $senderForPreview=$importSenderLocation;$matchedZoneModel=null;$suggestedZoneModelName='Synthetic origin – '.count($preview['zone_numbers']).' Zonen';
  if(isset($_POST['direct_matrix_import'])||($_POST['action']??'')==='import_matrix_schema'){
   echo json_encode(['price_basis'=>$basis,'ok'=>$preview['ok'],'prices'=>$preview['rows'][1]['prices']??[]]);return;
  }
  require $viewRoot.'/app/Views/settings/tariff-matrix-preview.php';
 }catch(Throwable $e){$error=$e->getMessage();require $viewRoot.'/app/Views/settings/tariff-matrix-preview-error.php';}
 return;
}
$matrixBasePath='/system/settings/tariff-matrix';
$countryOptions=['AT'=>'Österreich'];$zoneModelOptions=$sizeOptions=$weightOptions=$visibleSets=$zoneModelOptionsForSet=$palletTypeOptions=$zones=$rows=$priceMap=$zonePlzMap=[];
$filterCountry=$filterZoneModel=$filterSize=$filterWeight='';
$set=['id'=>1,'name'=>'Synthetische Palettenmatrix','country_code'=>'AT','country_scope'=>'Premstätten','zone_model_id'=>1,'zone_model_name'=>'AT ab Premstätten','zone_model_sender_location'=>'Premstätten','pallet_type_name'=>'Palette','pallet_type_code'=>'PAL','loading_equipment_name'=>'Palette','loading_equipment_code'=>'PAL','tariff_basis'=>'pallet','valid_from'=>'','valid_to'=>'','currency'=>'EUR','is_default'=>0,'is_active'=>1];
require $viewRoot.'/app/Views/settings/tariff-matrix.php';
