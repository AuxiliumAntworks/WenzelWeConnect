<?php
require __DIR__.'/support/offer_warehouse_bootstrap.php';
require dirname(__DIR__).'/vendor/autoload.php';
$view=new App\Views\ViewRenderer();
$css=$view->render('offers/pdf/styles',['settings'=>['font_size_heading'=>12],'marginLeft'=>15,'marginRight'=>15,'fontFamily'=>'dejavusans','fontSizeBase'=>10,'signatureTextFontSize'=>10,'freightMatrixRowPadding'=>2]);
$pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/pdf-row-spacing-mpdf','default_font'=>'dejavusans','default_font_size'=>10,'simpleTables'=>true]);
$pdf->shrink_tables_to_fit=1;
$cases=[
 ['surcharge.fuel','Treibstoffzuschläge',['Dieselpreise von','bis','Aufschlag'],[['€ 1,000','€ 1,081','0%'],['€ 1,496','€ 1,531','1%'],['€ 1,532','€ 1,567','2%'],['je weitere € 0,035 ein weiteres % Zuschlag','','']]],
 ['surcharge.length','Längenzuschläge',['von','bis','Tarif'],[['Ab 2,00 m','bis 4,00 m','€ 32,20 je Lademittel'],['Ab 4,01 m','bis 6,00 m','€ 45,70 je Lademittel'],['Ab 6,01 m','bis 13,60 m','auf Anfrage, Tagespreis']]],
 ['custom.text.lade_entladebedingungen','Lade- & Entladebedingungen',['Ladungsmenge','Tarif'],[['1–6 Europaletten mit max. 3.000 kg','Entladung mittels Ladebordwand inkludiert'],['Ab 7 Paletten ab max. 3.001 kg','auf Anfrage']]],
 ['custom.text.lvs_versicherung','LVS-Versicherung',['Versicherungssumme bis EUR','Prämie SP in EUR','Prämie LP in EUR'],array_fill(0,14,['2.500,00 €','2,84 €','5,69 €'])],
];
$pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);
$captured=isset($argv[2])&&$argv[2]==='tenant';
foreach($cases as [$code,$title,$headers,$rows]){
 $kind=$code==='custom.text.lade_entladebedingungen'?'table':'scale';
 $block=['block_code'=>$code,'config_json'=>json_encode(['editor'=>$kind])];
 $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows];
 $html=$captured?($kind==='table'?(new App\Tenancy\TenantOfferPdfTable())->render($block,$data):(new App\Tenancy\TenantOfferPdfScale())->render($block,$data)):App\Views\OfferBlockRenderer::structuredHtml($block,$data);
 $pdf->WriteHTML('<h3>'.htmlspecialchars($title).'</h3>'.$html);
}
$pdf->AddPage();
$modules=[];
for($i=0;$i<30;$i++)$modules[]=['type'=>'storage','title'=>'Lagerleistung '.($i+1),'unit'=>'per_month_per_sqm','price_value'=>($i===0?'0':'12,50'),'description'=>$i%4===0?"Längere Beschreibung mit mehreren Zeilen zur vollständigen Darstellung von Lagerleistungen\nWeitere vereinbarte Details":'','is_active'=>true];
$modules[]=['type'=>'storage','title'=>'INAKTIV','is_active'=>false];
$html=App\Views\OfferWarehouseRenderer::pdfHtml(['warehouse_modules'=>$modules]);
$pdf->WriteHTML('<h3>Lagerlogistik</h3>'.$html);
$pdf->AddPage();
$pdf->WriteHTML('<h3>Lange mehrseitige Staffel</h3>'.App\Views\OfferBlockRenderer::structuredHtml(['block_code'=>'surcharge.length','config_json'=>'{"editor":"scale"}'],['scale_headers'=>['von','bis','Tarif'],'scale_rows'=>array_fill(0,95,['Ab 6,01 m','bis 13,60 m','Individuelle Vereinbarung für Sendungen mit sehr langen Lademitteln und zusätzlichem Aufwand'])]));
$pdf->Output($argv[1],Mpdf\Output\Destination::FILE);
echo 'PDF pages: '.$pdf->page."\n";
