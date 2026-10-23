<?php
declare(strict_types=1);
define('SERVICE_SEARCH_TEST_NO_RENDER', true);
require __DIR__.'/support/offer_service_parcel_filter_page.php';
use App\Services\OfferServicesSettingsService;
function parcelCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function parcelPage(array $query,string $path='/system/settings/services'):DOMXPath {
 $_GET=$query;$_SERVER['REQUEST_METHOD']='GET';ob_start();
 try{(new OfferServicesSettingsService())->handle($path);$html=ob_get_contents();}finally{ob_end_clean();}
 $doc=new DOMDocument();@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);return new DOMXPath($doc);
}
function parcelIds(DOMXPath $page):array {
 $ids=[];foreach($page->query('//table//a[@title="Bearbeiten"]') as $a){parse_str((string)parse_url($a->getAttribute('href'),PHP_URL_QUERY),$q);$ids[]=(int)$q['edit'];}sort($ids);return $ids;
}
foreach([
 [['freight_type'=>'__parcel'],[20,21,27]],
 [['freight_type'=>'__parcel','type_category'=>'additional_service'],[20,27]],
 [['freight_type'=>'__parcel','type_category'=>'surcharge'],[21]],
 [['freight_type'=>'__parcel','type_category'=>'transit_time'],[]],
 [['freight_type'=>'__parcel','sector'=>'road'],[20,21]],
 [['freight_type'=>'__parcel','sector'=>'__all'],[21]],
 [['freight_type'=>'__parcel','q'=>'abholung','sector'=>'road'],[20]],
 [['freight_type'=>'__parcel','q'=>'fehlt'],[]],
 [['freight_type'=>'piece_goods'],[20,21,22,23,24,26,27]],
] as [$query,$expected]){
 $reads=$serviceOptionsPdo->catalogReads;$page=parcelPage($query);
 parcelCheck(parcelIds($page)===$expected,'Unexpected rows: '.json_encode($query));
 parcelCheck($serviceOptionsPdo->catalogReads-$reads===1,'Additional catalog query');
 parcelCheck($page->query('//select[@name="linked_service_option_id"]/option')->length===15,'Linked catalog narrowed');
 parcelCheck($page->query('//select[@name="freight_type"]/option[@selected and @value="'.$query['freight_type'].'"]')->length===1,'Selection lost');
}
$query=['freight_type'=>'__parcel','type_category'=>'additional_service','sector'=>'road','q'=>'abholung'];
foreach(['/system/settings/services','/system/offers/services'] as $path){
 $page=parcelPage($query,$path);
 foreach($page->query('//a[@title="Bearbeiten"]|//div[@class="w-services-tools"]/a') as $a){
  parse_str((string)parse_url($a->getAttribute('href'),PHP_URL_QUERY),$params);
  parcelCheck(array_diff_assoc($query,$params)===[],'Link loses filter');
  parcelCheck(parse_url($a->getAttribute('href'),PHP_URL_PATH)===$path,'Alias lost');
 }
 $page=parcelPage($query+['edit'=>20],$path);
 parcelCheck(str_starts_with($page->evaluate('string(//input[@name="title"]/@value)'),'Paketabholung'),'Edit load failed');
 parcelCheck($page->query('//a[text()="Zurücksetzen" or contains(.,"Zurücksetzen")][@href="'.$path.'"]')->length===1,'Reset incorrect');
 foreach(['save','delete'] as $action){
  $_GET=$query;$_SERVER['REQUEST_METHOD']='POST';
  $_POST=['_csrf'=>'synthetic','custom_parameters_present'=>'1','action'=>$action,'id'=>20,'title'=>'Paketabholung','service_type'=>'additional_service','category_codes'=>['piece_goods'],'piece_goods_scope'=>'parcel','price_mode'=>'absolute','price_value'=>'4.47','is_active'=>'1'];
  try{(new OfferServicesSettingsService())->handle($path);throw new RuntimeException('Missing redirect');}
  catch(LogicException $e){parse_str((string)parse_url($e->getMessage(),PHP_URL_QUERY),$params);parcelCheck(array_diff_assoc($query,$params)===[],'POST redirect loses filter');}
 }
}
// Old schemas cannot accidentally make this special filter display the whole catalog.
$serviceOptionsPdo->query('ALTER TABLE offer_service_options DROP COLUMN piece_goods_scope');
$page=parcelPage(['freight_type'=>'__parcel']);
parcelCheck(parcelIds($page)===[],'Missing schema broadens filter');
parcelCheck($page->query('//select[@name="freight_type"]/option[@value="__parcel"]')->length===0,'Option visible before scope schema');
echo "parcel catalog filter: exact scope, type/freight/sector/search combinations, inactive rows, edit/refresh/reset/save/deactivate, both routes, old schema and single catalog read passed (auth stubbed)\n";
