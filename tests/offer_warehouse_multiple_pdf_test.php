<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_warehouse_test.php';
$out=getenv('WAREHOUSE_MULTI_PDF_OUTPUT')?:sys_get_temp_dir().'/weconnect-warehouse-multiple-pdf';if(!is_dir($out))mkdir($out,0700,true);
$fixture=$stand;
$fixture['warehouse_catalog']['locations']=[['name'=>'Lager Werndorf','order_email'=>'werndorf@example.invalid','order_email_name'=>'','delivery_hours'=>['mon'=>[['from'=>'07:00','to'=>'12:00'],['from'=>'13:00','to'=>'16:30']]]],['name'=>'Lager St. Michael','order_email'=>'stmichael@example.invalid','order_email_name'=>'','delivery_hours'=>['tue'=>[],'fri'=>[['from'=>'08:00','to'=>'12:00']]]]];
$fixture['warehouse_catalog']['external_locations']=[['name'=>'Externes Lager Nord','address'=>'Teststraße 8, 8010 Graz, Österreich','delivery_hours'=>['mon'=>[['from'=>'09:00','to'=>'15:00']]]],['name'=>'Externes Lager Süd','address'=>'Musterweg 12, 12345 Musterstadt, Deutschland','delivery_hours'=>null]];
$multi=$data;$multi['warehouse']['warehouse_locations']=[['name'=>'Lager Werndorf','order_email'=>'werndorf@example.invalid','order_email_name'=>'','show_order_email'=>true,'show_booking_email'=>false],['name'=>'Lager St. Michael','order_email'=>'stmichael@example.invalid','order_email_name'=>'','show_order_email'=>false,'show_booking_email'=>true]];
$multi['warehouse']['warehouse_external_locations']=array_map(static fn($row)=>['name'=>$row['name'],'address'=>$row['address']],$fixture['warehouse_catalog']['external_locations']);
$fixture['content']['offer_block_instances'][1]['data_json']=json_encode($multi,JSON_THROW_ON_ERROR);$fixture['content']['offer_block_instances'][1]['title']='Logistikkosten';$fixture['content']['offer']['template_id']=201;
$renderer=new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf');
$clearedBlock=$fixture['content']['offer_block_instances'][1];
$clearedBlock['library_default_data_json']=json_encode($multi,JSON_THROW_ON_ERROR);
$cleared=['warehouse'=>['warehouse_locations'=>[],'warehouse_external_locations'=>[]]];
$clearedBlock['data_json']=json_encode($cleared,JSON_THROW_ON_ERROR);
$clearedEffective=(new App\Tenancy\TenantOfferPdfWarehouse())->prepare($clearedBlock,$cleared,$fixture);
warehousePdfAssert($clearedEffective['warehouse_locations']===[]&&$clearedEffective['warehouse_external_locations']===[],'Cleared selections inherited template warehouses');
foreach(['annual','daily'] as $kind){
 $fixture['catalogs']['template'][201]=['id'=>201,'pdf_layout_key'=>$kind];
 $html=$composer->compose($fixture)['body_html'];
 foreach(['Lager Werndorf','Lager St. Michael','Externes Lager Nord','Externes Lager Süd','Österreich','Deutschland','07:00–12:00','09:00–15:00','geschlossen','werndorf@example.invalid'] as $text)warehousePdfAssert(str_contains($html,$text),'Missing multiple PDF text '.$text);
 warehousePdfAssert(!str_contains($html,'stmichael@example.invalid'),'Hidden location mail printed');
 file_put_contents($out.'/'.$kind.'-multiple.pdf',$renderer->render($sign($fixture)));
 $long=$fixture;$longData=$multi;$longData['warehouse']['warehouse_external_locations']=[];$long['warehouse_catalog']['external_locations']=[];$windows=[];
 for($i=0;$i<12;$i++)$windows[]=['from'=>sprintf('%02d:00',$i*2),'to'=>sprintf('%02d:45',$i*2)];
 for($i=1;$i<=8;$i++){
  $row=['name'=>'Externer Lagerstandort '.$i.' mit sehr langer Standortbezeichnung und zusätzlichem Hallenhinweis','address'=>'Synthetische Teststraße '.$i.', Halle Nord, Anlieferung Rampe 12, 8010 Graz, Österreich','delivery_hours'=>array_fill_keys(array_keys(App\Services\WarehouseDeliveryHours::DAYS),$windows)];
  $long['warehouse_catalog']['external_locations'][]=$row;$longData['warehouse']['warehouse_external_locations'][]=['name'=>$row['name'],'address'=>$row['address']];
 }
 $long['content']['offer_block_instances'][1]['data_json']=json_encode($longData,JSON_THROW_ON_ERROR);
 file_put_contents($out.'/'.$kind.'-long.pdf',$renderer->render($sign($long)));
}
warehousePdfAssert($guard->calls===0,'Multiple warehouse PDF queried live database');
echo "PASS actual mPDF: annual/daily multiple locations, independent mail visibility, external addresses, long multi-page schedules, zero live reads.\n";
