<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$assert=static function(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);};
$note='je weitere € 0,035 ein weiteres % Zuschlag';
$headers=['Dieselpreise von','bis','Aufschlag'];
$normal=['€ 1,000','€ 1,081','0%'];
$block=['block_code'=>'surcharge.fuel','config_json'=>'{"editor":"scale"}'];
$adapter=new App\Tenancy\TenantOfferPdfScale();
foreach([
 [$normal,[$note]],
 [$normal,[$note,'','']],
 [[$note],$normal],
 [$normal,[$note],$normal],
 [[$note,'zusätzlicher Wert','']],
 [[$note],['je weitere € 0,070 zwei weitere % Zuschlag']],
] as $rows){
 $data=['scale_headers'=>$headers,'scale_rows'=>$rows];
 $html=App\Views\OfferBlockRenderer::structuredHtml($block,$data);
 $captured=$adapter->render($block,$data);
 $assert($html===$captured,'Ausgabepfade unterscheiden sich.');
 $dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);$xp=new DOMXPath($dom);
 $rendered=iterator_to_array($xp->query('//tbody/tr'));
 $assert(count($rendered)===count($rows),'Zeilen verloren/verdoppelt.');
 foreach($rendered as $i=>$tr){
  $single=str_starts_with($rows[$i][0],'je weitere')&&count(array_filter($rows[$i],fn($v)=>trim($v)!==''))===1;
  $cells=$xp->query('td',$tr);$assert($cells->length===($single?1:3),'Hinweis-/Preiszeile falsch aufgeteilt.');
  foreach($rows[$i] as $j=>$value){if($single&&$j>0)continue;$assert($cells->item($j)->textContent===$value,'Zelleninhalt verändert.');}
 }
 $assert(!str_contains($html,'colspan'),'Seitenrandkritischer Colspan ergänzt.');
 $assert(str_contains(App\Views\OfferBlockRenderer::structuredPlain($block,$data),$note),'Klartext verliert Hinweis.');
}
$other=['block_code'=>'surcharge.length','config_json'=>'{"editor":"scale"}'];
$html=App\Views\OfferBlockRenderer::structuredHtml($other,['scale_headers'=>$headers,'scale_rows'=>[[$note]]]);
$assert(substr_count($html,'<td')===3,'Andere Staffel verändert.');
if(isset($argv[1])){
 $css=(new App\Views\ViewRenderer())->render('offers/pdf/styles',['settings'=>[],'marginLeft'=>20,'marginRight'=>20,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/fuel-note-test','default_font'=>'dejavusans','default_font_size'=>10,'margin_left'=>20,'margin_right'=>20,'simpleTables'=>true]);$pdf->shrink_tables_to_fit=1;
 $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
 $pdf->WriteHTML('<div style="height:250mm;">Synthetischer Seitenumbruchtest</div>');
 $pdf->WriteHTML($adapter->render($block,['scale_headers'=>$headers,'scale_rows'=>array_merge(array_fill(0,3,$normal),[[$note],$normal])]));
 $pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
}
echo "PASS: Treibstoffhinweise einspaltig, Preise dreispaltig, beide PDF-Pfade, Werte/Reihenfolge und Klartext erhalten.\n";
