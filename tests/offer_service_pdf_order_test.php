<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Views\OfferServiceOptionsRenderer as Renderer;
use App\Tenancy\TenantOfferPdfServices;
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$block=['id'=>10,'offer_id'=>1,'block_code'=>'surcharge.additional_services'];
$items=[
 ['title'=>'Zusatzleistung B','description'=>'Beschreibung B','price_value'=>'15','countries'=>[]],
 ['title'=>'Express Z','description'=>'Zustellung am Folgetag','transit_time'=>'24 Stunden','price_value'=>'23.92','countries'=>[],'source_service_id'=>7],
 ['title'=>'Zusatzleistung A','description'=>'Beschreibung A','price_value'=>'12','countries'=>[]],
 ['title'=>'Fixtermin A','description'=>'Vereinbarter Zustelltag','price_value'=>'19.88','countries'=>[],'source_service_id'=>12],
];
$original=$items;
$stand=['tenant_id'=>1,'offer_id'=>1,'content'=>['offer'=>['id'=>1,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()]];
$adapter=new TenantOfferPdfServices();
$tenant=static fn(array $values):string=>$adapter->render($stand,$block,$adapter->items($block,['service_options_source'=>'offer_snapshot','service_options'=>$values]));
$ordered=static function(string $output,array $titles)use($assert):void{
 $previous=-1;
 foreach($titles as $title){$position=strpos($output,$title);$assert($position!==false&&$position>$previous,'Missing or wrongly ordered: '.$title);$assert(substr_count($output,$title)===1,'Duplicated: '.$title);$previous=$position;}
};
foreach([Renderer::pdfHtml($block,$items),Renderer::plain($block,$items),$tenant($items)] as $output){
 $ordered($output,['Express Z','Fixtermin A','Zusatzleistung B','Zusatzleistung A']);
 foreach(['Beschreibung B','Beschreibung A','24 Stunden','23,92','19,88'] as $text)$assert(str_contains($output,$text),'Content lost: '.$text);
}
$assert($items===$original,'Input values or stored order changed.');
foreach([[],[$items[0],$items[2]],[$items[1],$items[3]]] as $values){
 foreach([Renderer::pdfHtml($block,$values),Renderer::plain($block,$values),$tenant($values)] as $output)$ordered($output,array_column($values,'title'));
}
$other=['block_code'=>'surcharge.transit_time'];
$ordered(Renderer::plain($other,$items),array_column($items,'title'));
$ordered(Renderer::pdfHtml($other,$items),array_column($items,'title'));
if(isset($argv[1])){
 $long=[];
 for($i=1;$i<=12;$i++)$long[]=array_replace($items[$i%2],['title'=>'Position '.sprintf('%02d',$i).' mit langer Bezeichnung','description'=>str_repeat('Vollständige Beschreibung und vereinbarte Bedingungen. ',4)]);
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-order-mpdf','default_font'=>'dejavusans']);
 $pdf->simpleTables=true;$pdf->shrink_tables_to_fit=1;
 $pdf->WriteHTML('<h3>Zusatzleistungen</h3>'.Renderer::pdfHtml($block,$items));
 $pdf->AddPage();$pdf->WriteHTML('<h3>Mandanten-PDF</h3>'.$tenant($items));
 $pdf->AddPage();$pdf->WriteHTML('<h3>Lange Inhalte</h3>'.Renderer::pdfHtml($block,$long));
 $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
 $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('Zusatzleistungen');$native->paragraph(Renderer::plain($block,$items));file_put_contents($argv[1].'.native.pdf',$native->output());
}
echo "PDF service order: legacy, tenant, native, stable internal order, unchanged values, empty/single groups and unrelated transit passed.\n";
