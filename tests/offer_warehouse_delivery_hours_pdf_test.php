<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_warehouse_test.php';
$out=getenv('WAREHOUSE_HOURS_PDF_OUTPUT')?:sys_get_temp_dir().'/weconnect-warehouse-hours-pdf';
if(!is_dir($out))mkdir($out,0700,true);
$hours=['mon'=>[['from'=>'07:00','to'=>'12:00'],['from'=>'13:00','to'=>'16:30']],'tue'=>[],'wed'=>null,'thu'=>[['from'=>'08:00','to'=>'17:00']],'fri'=>[['from'=>'08:00','to'=>'12:00']]];
$fixture=$stand;$fixture['warehouse_catalog']['locations'][0]['delivery_hours']=$hours;
$fixture['content']['offer_block_instances'][1]['title']='Logistikkosten';
$fixture['content']['offer']['template_id']=201;
$renderer=new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf');
foreach(['annual','daily'] as $kind){
 $fixture['catalogs']['template'][201]=['id'=>201,'pdf_layout_key'=>$kind];
 $old=$fixture;unset($old['warehouse_catalog']['locations'][0]['delivery_hours']);
 foreach(['before'=>$old,'after'=>$fixture] as $state=>$value){
  $html=$composer->compose($value)['body_html'];
  warehousePdfAssert(str_contains($html,'Anlieferzeiten:')===($state==='after'),'Wrong hours visibility '.$kind.' '.$state);
  file_put_contents($out.'/'.$kind.'-'.$state.'.pdf',$renderer->render($sign($value)));
 }
 $long=$fixture;$windows=[];
 for($i=0;$i<12;$i++)$windows[]=['from'=>sprintf('%02d:00',$i*2),'to'=>sprintf('%02d:45',$i*2)];
 $long['warehouse_catalog']['locations'][0]['delivery_hours']=array_fill_keys(array_keys(App\Services\WarehouseDeliveryHours::DAYS),$windows);
 $longName='Synthetischer Lagerstandort mit sehr langer Standortbezeichnung und Zusatz Halle Nord / Rampe 24';
 $long['warehouse_catalog']['locations'][0]['name']=$longName;
 $longData=$data;$longData['warehouse']['warehouse_location']=$longName;
 $longData['warehouse']['warehouse_notes']="Lange ergänzende Hinweise zur Anlieferung.\nAnmeldung vor dem Befahren des Lagergeländes.";
 $long['content']['offer_block_instances'][1]['data_json']=json_encode($longData,JSON_THROW_ON_ERROR);
 file_put_contents($out.'/'.$kind.'-long.pdf',$renderer->render($sign($long)));
}
warehousePdfAssert($guard->calls===0,'PDF consulted live database');
echo "PASS: actual mPDF, annual/daily before/after and maximum delivery windows, zero live reads.\n";
