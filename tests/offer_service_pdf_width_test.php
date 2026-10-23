<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Views\OfferServiceOptionsRenderer as Renderer;
$items=[];
foreach([
 ['Bearbeitungsgebühr für Aus-/Einfuhrzollformalitäten','bei Versand in ein Drittland\nje Vorgang','73.53'],
 ['Inselzuschlag','','63.06'],
 ['LKW Maut Drittland','','0.92'],
 ['LKW-Maut Deutschland','für die deutsche Wegstrecke laut deutscher Mauttarifverordnung','0.49'],
 ['LKW-Maut EU','','0.92'],
 ['LKW-Maut Österreich/Paket','für die österreichische Wegstrecke, laut österreichischer Mauttarifverordnung','0.40'],
] as [$title,$description,$price]) $items[]=['title'=>$title,'description'=>str_replace('\\n',"\n",$description),'price_mode'=>'per_package','price_value'=>$price,'countries'=>[],'service_type'=>'surcharge'];
$items[]=['title'=>'Telefonische Avisierung und Zustellabstimmung mit dem Empfänger','description'=>'Der vollständige Leistungstext soll die verfügbare Breite gut nutzen, ohne unnötig früh umzubrechen.','price_mode'=>'absolute','price_value'=>'12345.67','price_note'=>'je vereinbartem Zustelltermin','countries'=>[]];
$items[]=['title'=>'Zusatzleistung mit einem langen individuellen Hinweis','description'=>str_repeat('Vollständige Bedingungen und Hinweise bleiben erhalten. ',4),'price_mode'=>'on_request','price_value'=>'','countries'=>[]];
$items[]=['title'=>'Enthaltene Leistung','description'=>'Unveränderte Konditionen.','included'=>true,'countries'=>[]];
$items[]=['title'=>'Weitere Laufzeit','description'=>'Unveränderte hälftige Aufteilung.','source_service_id'=>7,'price_mode'=>'absolute','price_value'=>'19.88','countries'=>[]];
$block=['id'=>99,'offer_id'=>10,'block_code'=>'surcharge.additional_services'];
$html=Renderer::pdfHtml($block,$items);
$baseline=($argv[2]??'')==='before';
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
foreach($xp->query('//table[contains(@class,"service-options-compact")]') as $table){
 $heads=$xp->query('./thead/tr[1]/th',$table);$transit=str_contains($heads->item(1)->getAttribute('class'),'transit-price-cell');
 $left=(!$baseline&&!$transit)?75:50;$right=100-$left;
 contactRoleAssert(str_contains($heads->item(0)->getAttribute('style'),'width:'.$left.'%'),'Text width mismatch');
 contactRoleAssert(str_contains($heads->item(1)->getAttribute('style'),'width:'.$right.'%'),'Price width mismatch');
 foreach($xp->query('./tbody/tr[td[2]]',$table) as $row){$cells=$xp->query('./td',$row);contactRoleAssert(str_contains($cells->item(0)->getAttribute('style'),'width:'.$left.'%')&&str_contains($cells->item(1)->getAttribute('style'),'width:'.$right.'%'),'Body/header widths differ');}
}
$stand=['tenant_id'=>1,'offer_id'=>10,'content'=>['offer'=>['id'=>10,'tenant_id'=>1,'customer_id'=>1]],'parties'=>['recipient'=>['id'=>1]],'design'=>['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()]];
$adapter=new App\Tenancy\TenantOfferPdfServices();$tenant=$adapter->render($stand,$block,$adapter->items($block,['service_options_source'=>'offer_snapshot','service_options'=>$items]));
contactRoleAssert(str_contains($tenant,$baseline?'width:50%':'width:75%'),'Captured renderer does not share layout');
if(isset($argv[1])){
 $out=$argv[1];if(!is_dir($out))mkdir($out,0700,true);
 file_put_contents($out.'/html.html',$html);file_put_contents($out.'/native.txt',Renderer::plain($block,$items));
 foreach(['annual','daily'] as $kind){
  $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','default_font_size'=>10,'margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20]);$pdf->simpleTables=true;$pdf->shrink_tables_to_fit=1;
  $css=App\Views\OfferPdfDocumentRenderer::styles(['font_family'=>'dejavusans','font_size_base'=>10,'pdf_template_kind'=>$kind]);
  $pdf->WriteHTML('<style>'.$css.'</style><h3>Zusatzleistungen und Zuschläge</h3>'.$html);
  $pdf->AddPage();$pdf->WriteHTML('<h3>Lange Inhalte</h3>'.Renderer::pdfHtml($block,array_map(static fn($i)=>array_replace($items[7],['title'=>'Zusatzleistung '.$i]),range(1,35))));
  $pdf->Output($out.'/'.$kind.'.pdf','F');
 }
 $native=new App\Pdf\SimplePdf();$native->addPage();$native->heading('Zusatzleistungen und Zuschläge');$native->paragraph(Renderer::plain($block,$items));file_put_contents($out.'/native.pdf',$native->output());
}
echo "PASS service widths: surcharge/additional, header/body, transit preserved, captured path; long descriptions and prices, included/on-request, multipage and native fixtures.\n";
