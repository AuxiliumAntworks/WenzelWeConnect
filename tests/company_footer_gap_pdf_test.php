<?php
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
contactTestSettings(['pdf_footer_enabled'=>'1','pdf_font_size_footer'=>'7','pdf_footer_left_template'=>'Alle Angaben sind in Euro, netto zzgl. 20% Ust.<br>{{offer_number}} / {{offer_date}} / {{customer_name}}']);
$out=getenv('WECONNECT_COMPANY_GAP_OUTPUT') ?: sys_get_temp_dir().'/weconnect-company-gap';
if(!is_dir($out))mkdir($out,0700,true);
$layout=['company_line_1'=>'Wenzel Logistics GmbH','company_line_2'=>'Am Terminal 5A, 8402 Werndorf, Österreich | +43 3136 60 60 - 0 | office@wenzel-logistics.com | wenzel-logistics.com','company_line_3'=>'Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz','company_font_size_pt'=>8,'company_bottom_mm'=>18];
foreach ([18,18.5] as $bottom) {
 $layout['company_bottom_mm']=$bottom;
 $pdf=new Mpdf\Mpdf(['margin_left'=>15,'margin_right'=>15,'default_font'=>'Helvetica']);
 $pdf->SetHTMLFooter(App\Views\OfferPdfDocumentRenderer::footerHtml(pdfGenerationTestOffer()));
 $pdf->WriteHTML('<p>Synthetische Abstandsprüfung</p>'.App\Services\OfferPdfCoverCompany::html($layout,15,15));
 $pdf->Output($out.'/gap-'.$bottom.'.pdf','F');
 $native=new App\Pdf\SimplePdf(15,15,20,20);
 $native->setFooter(App\Views\OfferPdfDocumentRenderer::footerPlainLeft(pdfGenerationTestOffer()),7);
 $native->paragraph('Synthetische Abstandsprüfung');
 App\Services\OfferPdfCoverCompany::native($native,$layout,15,15);
 file_put_contents($out.'/native-gap-'.$bottom.'.pdf',$native->output());
}
