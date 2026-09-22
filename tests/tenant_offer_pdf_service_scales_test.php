<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_services_test.php';
$scales=new App\Tenancy\TenantOfferPdfServiceScales();
$rows=[['label'=>'Zone & Nord','runtime'=>'1 Werktag','price'=>'0 EUR','note'=>'Synthetisch'],['staffel'=>'Süd','transit_time'=>'2 Werktage','value'=>'-5 EUR','hint'=>'Test'],['label'=>'West','runtime'=>'3 Werktage'],['label'=>'Ost','runtime'=>'4 Werktage']];
$normal=$scales->rows(['scale_rows'=>$rows]);
documentAssert($normal[1]['price']==='-5 EUR'&&count($normal)===4,'Scale values/aliases lost');
documentAssert($scales->rows(['scale_json'=>json_encode($rows)])===$normal,'Stored JSON scale not read');
documentAssert($scales->rows(['scale_rows'=>[],'scale_json'=>json_encode($rows)])===[],'Explicit empty scale revived');
foreach([['scale_rows'=>[['label'=>'A','staffel'=>'B']]],['scale_rows'=>[['label'=>['nested']]]],['scale_rows'=>[['label'=>'A','hidden'=>'lost']]],['scale_rows'=>'A | B | C'],['scale_rows'=>array_fill(0,2001,['label'=>'A'])]] as $bad){
 try{$scales->rows($bad);throw new RuntimeException('Invalid service scale accepted');}catch(DomainException){}
}
$scaled=$services;
foreach([4,5] as $index){
 $d=json_decode($scaled['content']['offer_block_instances'][$index]['data_json'],true);
 $d['service_options'][0]['scale_rows']=$rows;
 $scaled['content']['offer_block_instances'][$index]['data_json']=json_encode($d);
}
$html=$composer->compose($scaled)['body_html'];
documentAssert(substr_count($html,'Zone &amp; Nord')===2&&substr_count($html,'Ost')===2,'Additional/transit scale omitted rows');
$pdf=$renderer->render($sign($scaled));
$long=$scaled;$d=json_decode($long['content']['offer_block_instances'][4]['data_json'],true);$d['service_options'][0]['scale_rows']=[];
for($i=1;$i<=120;$i++)$d['service_options'][0]['scale_rows'][]=['label'=>'STAFFELZEILE-'.$i,'runtime'=>'2 Werktage','price'=>'0 EUR','note'=>'Gespeicherte Testzeile'];
$long['content']['offer_block_instances'][4]['data_json']=json_encode($d);$longPdf=$renderer->render($sign($long));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($longPdf))>2,'Long additional scale did not paginate');
documentAssert($guard->calls===0,'Scale rendering performed live reads');
if($path=getenv('TENANT_SERVICE_SCALES_TEST_PDF')){file_put_contents($path,$pdf);file_put_contents($path.'.long.pdf',$longPdf);}
echo "Service scales: aliases, JSON/empty precedence, both layouts, strict fields, escaping, long PDF pagination and zero live reads passed.\n";
