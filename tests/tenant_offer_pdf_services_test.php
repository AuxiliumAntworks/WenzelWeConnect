<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$item=['title'=>'Avisierung & Zustellung','description'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Für {customer.name}.']]]]),'transit_time'=>'1–2 Werktage','price_mode'=>'percent_freight','price_value'=>'2,5','minimum_value'=>'5','countries'=>['AT'],'included'=>false];
$data=['service_options_source'=>'offer_snapshot','service_options'=>[$item]];
$block=['id'=>10,'offer_id'=>7,'block_code'=>'surcharge.additional_services','title'=>'Zusatzleistungen','data_json'=>json_encode($data),'sort_order'=>10];
$services=$stand;$services['content']['offer_block_instances'][]=$block;$services['destination_countries']=['AT'=>'Österreich'];
$adapter=new App\Tenancy\TenantOfferPdfServices();$items=$adapter->items($block,$data);
$html=$adapter->render($services,$block,$items);
foreach(['Avisierung &amp; Zustellung','2,50 %','5,00','Österreich','Synthetischer Kunde'] as $needle)documentAssert(str_contains($html,$needle),'Missing service output: '.$needle);
$included=$items;$included[0]['included']=true;
documentAssert(str_contains($adapter->render($services,$block,$included),'im Angebot enthalten'),'Included status lost');
foreach(['linked','scale','mode','price','country','snapshot','title'] as $case){
 $bad=$data;
 if($case==='linked')$bad['service_options'][0]['linked_service_option_id']='invalid';
 if($case==='scale')$bad['service_options'][0]['scale_rows']=[['label'=>['invalid']]];
 if($case==='mode')$bad['service_options'][0]['price_mode']='unknown';
 if($case==='price')$bad['service_options'][0]['price_value']=['abc'];
 if($case==='country')$bad['service_options'][0]['countries']=['invalid'];
 if($case==='snapshot')unset($bad['service_options_source']);
 if($case==='title')$bad['service_options'][0]['title']='';
 try{$adapter->items($block,$bad);throw new RuntimeException('Bad service accepted: '.$case);}catch(DomainException){}
}
// 27.11.2026 (Wenzel-Umschaltung): Textwerte wie „15,00 €“ gibt der bisherige Weg unverändert aus.
$textMinimum=$data;$textMinimum['service_options'][0]['minimum_value']='15,00 €';
documentAssert(($adapter->items($block,$textMinimum)[0]['minimum_value']??null)==='15,00 €','Text minimum value not passed through');
$missing=$services;$missing['destination_countries']=[];
try{$adapter->render($missing,$block,$items);throw new RuntimeException('Missing country accepted');}catch(DomainException){}
$transit=$block;$transit['id']=11;$transit['block_code']='surcharge.transit_time';$transit['title']='Laufzeit';
$transitData=['service_options'=>[['title'=>'Standardzustellung','transit_time'=>'2 Werktage','price_mode'=>'on_request','included'=>false,'countries'=>[]]]];
$transit['data_json']=json_encode($transitData);$services['content']['offer_block_instances'][]=$transit;
$transitHtml=$adapter->render($services,$transit,$adapter->items($transit,$transitData));
documentAssert(str_contains($transitHtml,'2 Werktage')&&str_contains($transitHtml,'auf Anfrage'),'Transit details missing');
$db=new PDO('sqlite::memory:');$db->exec("CREATE TABLE freight_countries(country_code TEXT,name TEXT);INSERT INTO freight_countries VALUES('AT','Österreich')");$db->beginTransaction();
documentAssert((new App\Tenancy\TenantOfferPdfCountries($db))->capture(['blocks'=>[$block]])===['AT'=>'Österreich'],'Service countries not captured');$db->rollBack();
$pdf=$renderer->render($sign($services));documentAssert($guard->calls===0,'Service rendering performed live queries');
if($path=getenv('TENANT_SERVICES_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured services: saved status, prices/minimums, descriptions, countries, transit, unsupported references and zero live reads passed.\n";
