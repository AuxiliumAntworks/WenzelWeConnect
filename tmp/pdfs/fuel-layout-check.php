<?php
require __DIR__.'/../../tests/support/offer_pdf_generation_bootstrap.php';
$block = pdfDocumentTestBlock('surcharge.fuel','Treibstoffzuschläge','scale');
$data = ['scale_headers'=>['Dieselpreise','von','bis','Aufschlag'], 'scale_rows'=>[['EUR / Liter','1,50','1,60','12,50 %'],['EUR / Liter','1,61','1,70','15,00 %']]];
$html = App\Views\OfferBlockRenderer::structuredHtml($block,$data);
$pdf = new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-tour-pdf', 'format'=>'A4', 'default_font'=>'Helvetica', 'default_font_size'=>10, 'simpleTables'=>true, 'packTableData'=>false]);
$pdf->WriteHTML('table.data { width:100%; border-collapse:collapse; margin-top:4mm; } table.data th { text-align:left; border-bottom:0.2mm solid #999; padding:2mm 1.5mm; font-weight:bold; } table.data td { border-bottom:0.1mm solid #ddd; padding:2mm 1.5mm; vertical-align:top; }', Mpdf\HTMLParserMode::HEADER_CSS);
$pdf->WriteHTML('<h3>Treibstoffzuschläge</h3>'.$html);
$pdf->Output(__DIR__.'/fuel-layout-check.pdf', 'F');
