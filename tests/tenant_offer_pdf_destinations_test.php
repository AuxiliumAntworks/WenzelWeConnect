<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$block=['id'=>10,'offer_id'=>7,'block_code'=>'freight.destination','title'=>'Abholung und Lieferung','sort_order'=>10,'content'=>'Die folgenden Adressen gelten für dieses Angebot.'];
$data=['destinations'=>['pickup'=>['name'=>'Lager & Versand','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien','country'=>'at'],
 'delivery'=>['label'=>'Empfänger','name'=>'Testkunde','street'=>'Beispielweg 2','zip'=>'80331','city'=>'München','country'=>'DE']],'post_content'=>'Bitte vor Anlieferung avisieren.'];
$block['data_json']=json_encode($data);$destination=$stand;$destination['content']['offer_block_instances'][]=$block;
$destination['destination_countries']=['AT'=>'Österreich','DE'=>'Deutschland'];
$html=$composer->compose($destination)['body_html'];
foreach(['Lager &amp; Versand','Teststraße 1','Deutschland','Bitte vor Anlieferung'] as $value)documentAssert(str_contains($html,$value),'Destination value missing: '.$value);
$adapter=new App\Tenancy\TenantOfferPdfDestinations();
$default=$block;$default['library_default_data_json']=json_encode($data);
documentAssert($adapter->data($default,[])['destinations']['pickup']['name']==='Lager & Versand','Captured address defaults missing');
foreach(['missing','nested','country','name','extra'] as $case){
 $bad=$destination;$raw=$data;
 if($case==='missing')unset($raw['destinations']['delivery']);
 if($case==='nested')$raw['destinations']['pickup']['street']=['nested'];
 if($case==='country')$raw['destinations']['pickup']['country']='invalid';
 if($case==='name')unset($bad['destination_countries']['AT']);
 if($case==='extra')$raw['destinations']['other']=['street'=>'Hidden'];
 $bad['content']['offer_block_instances'][4]['data_json']=json_encode($raw);
 try{$renderer->render($sign($bad));throw new RuntimeException('Invalid destination accepted: '.$case);}catch(DomainException){}
}
// Snapshot country names require a transaction and do not change after subsequent edits.
$countryDb=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$countryDb->exec("CREATE TABLE freight_countries(country_code TEXT,name TEXT);INSERT INTO freight_countries VALUES('AT','Österreich'),('DE','Deutschland'),('FR','Not used')");
$service=new App\Tenancy\TenantOfferPdfCountries($countryDb);
try{$service->capture(['blocks'=>[$block]]);throw new RuntimeException('Missing transaction accepted');}catch(LogicException){}
$emptyData=$default;$emptyData['data_json']='';
$countryDb->beginTransaction();documentAssert($service->capture(['blocks'=>[$emptyData]])===$destination['destination_countries'],'Country capture ignored template with empty instance JSON');$countryDb->rollBack();
$countryDb->beginTransaction();$countries=$service->capture(['blocks'=>[$block]]);$countryDb->commit();
documentAssert($countries===$destination['destination_countries'],'Country capture includes wrong countries');
$countryDb->exec("UPDATE freight_countries SET name='Changed' WHERE country_code='AT'");
documentAssert($countries['AT']==='Österreich','Captured country changed retrospectively');
$countryDb->exec("DELETE FROM freight_countries WHERE country_code='DE'");$countryDb->beginTransaction();
try{$service->capture(['blocks'=>[$block]]);throw new RuntimeException('Missing country accepted');}catch(DomainException){}finally{$countryDb->rollBack();}
$pdf=$renderer->render($sign($destination));documentAssert($guard->calls===0,'Destination render queried live data');
if($path=getenv('TENANT_DESTINATION_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured destinations: both addresses, country capture, defaults, escaping, invalid data and zero live render reads passed.\n";
