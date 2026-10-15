<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_warehouse_test.php';
$out=getenv('WAREHOUSE_ADDRESS_PDF_OUTPUT')?:sys_get_temp_dir().'/weconnect-warehouse-address-pdf';
if(!is_dir($out))mkdir($out,0700,true);
$locations=[
 ['name'=>'Lager St. Michael','order_email'=>'stmichael@example.invalid','order_email_name'=>'','street'=>'Teststraße 12','postal_code'=>'8700','city'=>'St. Michael','country_code'=>'AT'],
 ['name'=>'Lager Wels','order_email'=>'wels@example.invalid','order_email_name'=>'','street'=>'Musterweg 3','postal_code'=>'4600','city'=>'Wels','country_code'=>'AT'],
];
$stored=json_decode($values,true,flags:JSON_THROW_ON_ERROR);
$stored['locations_json']=json_encode($locations,JSON_THROW_ON_ERROR);
$captureDb->prepare('UPDATE tenant_warehouse_catalogs SET values_json=? WHERE tenant_id=1')->execute([json_encode($stored,JSON_THROW_ON_ERROR)]);
$captureDb->beginTransaction();
$captured=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($captureDb))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);
$captureDb->commit();
warehousePdfAssert($captured['locations']===$locations,'Captured address differs from saved tenant catalog.');
$fixture=$stand;$fixture['warehouse_catalog']=$captured;
$fixture['warehouse_catalog']['storage_types']['Blocklager']='Blocklager';
$addressData=$data;
$addressData['warehouse']['warehouse_locations']=[['name'=>'Lager St. Michael','order_email'=>'saved@example.invalid','show_order_email'=>true],['name'=>'Lager Wels','order_email'=>'hidden@example.invalid','show_order_email'=>false]];
$addressData['warehouse']['warehouse_modules']=[['type'=>'custom','title'=>'Lagerkosten','unit'=>'per_crate','price_value'=>'12,50','storage_type'=>'Blocklager','loading_unit'=>'Europaletten','storage_location'=>'8700 St. Michael | 4600 Wels','quantity'=>'je Standort und Kalendermonat']];
$fixture['content']['offer_block_instances'][1]['data_json']=json_encode($addressData,JSON_THROW_ON_ERROR);
$fixture['content']['offer']['template_id']=201;
$renderer=new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf');
foreach(['annual','daily'] as $kind){
 $fixture['catalogs']['template'][201]=['id'=>201,'pdf_layout_key'=>$kind];
 $html=$composer->compose($fixture)['body_html'];
 foreach(['Teststraße 12','8700 St. Michael','Musterweg 3','4600 Wels','Österreich','Blocklager','Europaletten','je Standort und Kalendermonat'] as $text)warehousePdfAssert(str_contains($html,$text),'Missing '.$text);
 warehousePdfAssert(strpos($html,'Teststraße 12')<strpos($html,'Auftragsmail:'),'Address must precede order mail');
 warehousePdfAssert(!str_contains($html,'hidden@example.invalid')&&!str_contains($html,'(AT)'),'Hidden mail or country code printed');
 $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xpath=new DOMXPath($dom);
 warehousePdfAssert($xpath->query('//table[contains(@class,"warehouse-module-facts")]/tr')->length===4,'Facts must use four shared label/value rows');
 file_put_contents($out.'/'.$kind.'-address.pdf',$renderer->render($sign($fixture)));
 $long=$fixture;$longData=$addressData;
 $long['warehouse_catalog']['locations'][0]['street']='Lange synthetische Musterstraße 12 mit Anlieferung bei Halle Nord und zusätzlicher Rampenbeschreibung';
 $longData['warehouse']['warehouse_modules'][0]['description']='Synthetischer Beschreibungstext vor den ergänzenden Lagerangaben.';
 $longData['warehouse']['warehouse_modules'][0]['storage_location']=str_repeat('8700 St. Michael | 4600 Wels | ',8);
 $longData['warehouse']['warehouse_modules'][0]['quantity']=str_repeat('je Standort und Kalendermonat ',4);
 $long['content']['offer_block_instances'][1]['data_json']=json_encode($longData,JSON_THROW_ON_ERROR);
 file_put_contents($out.'/'.$kind.'-long.pdf',$renderer->render($sign($long)));
}
// A captured old catalog must stay old even after current master data gains addresses.
$oldHtml=App\Views\OfferWarehouseRenderer::pdfHtml($data['warehouse'],$stand['warehouse_catalog']);
warehousePdfAssert(!str_contains($oldHtml,'Teststraße 12')&&!str_contains($oldHtml,'Adresse:'),'Old snapshot was enriched from current data');
$escaped=App\Views\OfferWarehouseRenderer::pdfHtml($addressData['warehouse'],array_replace($fixture['warehouse_catalog'],['locations'=>[array_replace($locations[0],['street'=>'<script>alert(1)</script> & Straße'])]]));
warehousePdfAssert(str_contains($escaped,'&lt;script&gt;')&&!str_contains($escaped,'<script>'),'Address HTML was not escaped');
warehousePdfAssert($guard->calls===0,'Address PDF queried live database');
echo "PASS annual/daily address capture, address before mail, hidden mail, full country name, aligned facts structure, long values, old snapshot, escaping and no live reads.\n";
