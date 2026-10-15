<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\PdfLineStyleService as Lines;
$out=getenv('WECONNECT_LINE_OUTPUT')?:sys_get_temp_dir().'/weconnect-lines-pdf';
if(!is_dir($out))mkdir($out,0700,true);
$views=new App\Views\ViewRenderer();
$coverData=App\Services\OfferPdfDataService::coverData($offer,...App\Services\OfferPdfDataService::coverContacts($offer));
$coverData+=['offer'=>$offer,'documentLabel'=>'Angebot','documentNumber'=>$offer['offer_number'],'referenceOfferNumber'=>'','introSeparate'=>false,'introContentHtml'=>'<p>Einleitung der Tagespreisofferte.</p>','combinedSignatureHtml'=>'','pageBreak'=>''];
$body=$views->render('offers/pdf/cover',$coverData);
$section=$views->render('offers/logistics/section-pdf',['keepTogether'=>false,'showTitle'=>true,'sectionTitle'=>'1.1 Transportleistungen','inner'=>'<p>Vollständiger Inhalt des Bausteins.</p>']);
$lineStyles=Lines::values();
contactRoleAssert($lineStyles['pdf_line_01_color']===$lineStyles['pdf_line_02_color']&&$lineStyles['pdf_line_01_width_mm']===$lineStyles['pdf_line_02_width_mm'],'Initial types differ');
foreach(['before'=>[],'after'=>['metadata_line_style'=>'01','block_line_style'=>'02'],'custom'=>['metadata_line_style'=>'01','block_line_style'=>'02']] as $case=>$assignment) {
 $values=$case==='custom'?Lines::values(['pdf_line_01_color'=>'#123456','pdf_line_01_width_mm'=>'0.7','pdf_line_02_color'=>'#AA2200','pdf_line_02_width_mm'=>'1.1']):$lineStyles;
 foreach(['daily','annual'] as $kind) {
  $s=$settings+['cover_layout'=>$assignment,'pdf_template_kind'=>$kind,'line_styles'=>$values];
  $css=App\Views\OfferPdfDocumentRenderer::styles($s);
  if($kind==='annual'&&$case!=='before')contactRoleAssert($css===App\Views\OfferPdfDocumentRenderer::styles($settings+['pdf_template_kind'=>'annual']),'Annual CSS changed');
  $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_top'=>20,'margin_left'=>15,'margin_right'=>15]);
  $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($body.$section);
  file_put_contents($out.'/'.$kind.'-'.$case.'.pdf',$pdf->Output('','S'));
 }
}
// Optional comparison against the files captured before this work package.
$baseline=getenv('WECONNECT_LINE_BASELINE');
if($baseline) {
 $oldViews=new App\Views\ViewRenderer($baseline.'/app/Views');
 $oldSection=$oldViews->render('offers/logistics/section-pdf',['keepTogether'=>false,'showTitle'=>true,'sectionTitle'=>'1.1 Transportleistungen','inner'=>'<p>Vollständiger Inhalt des Bausteins.</p>']);
 $oldCss=$oldViews->render('offers/pdf/styles',['settings'=>$settings,'marginLeft'=>(float)($settings['margin_left']??15),'marginRight'=>(float)($settings['margin_right']??15),'fontFamily'=>(string)($settings['font_family']??'Helvetica'),'fontSizeBase'=>(float)($settings['font_size_base']??10),'signatureTextFontSize'=>App\Views\OfferSignatureRenderer::textFontSize(),'freightMatrixRowPadding'=>number_format(App\Services\OfferPdfSettingsService::freightMatrixRowPaddingMm(),2,'.','')]);
 $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_top'=>20,'margin_left'=>15,'margin_right'=>15]);
 $pdf->WriteHTML($oldCss,Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($body.$oldSection);
 file_put_contents($out.'/annual-original.pdf',$pdf->Output('','S'));
}
foreach(['metadata_line_style','block_line_style'] as $key) {
 foreach(['<style>',[],false,'03'] as $bad){try{App\Services\OfferPdfCoverLayout::values([$key=>$bad]);throw new RuntimeException('Invalid line accepted');}catch(InvalidArgumentException){}}
}
foreach(['#00','red','<style>'] as $bad){try{Lines::values(['pdf_line_01_color'=>$bad]);throw new RuntimeException('Invalid color accepted');}catch(DomainException){}}
foreach(['INF','NaN','0','3.01',[]] as $bad){try{Lines::values(['pdf_line_02_width_mm'=>$bad]);throw new RuntimeException('Invalid width accepted');}catch(DomainException){}}
// Both legacy and captured PDF composers consume the same saved CSS without live reads.
$captured=$stand;unset($captured['sha256']);$captured['content']['offer']['template_id']=99;
$captured['catalogs']['template'][99]=['id'=>99,'pdf_layout_key'=>'daily','pdf_cover_layout_json'=>json_encode(['metadata_line_style'=>'01','block_line_style'=>'02'])];
$captured['pdf_settings']=['tenant_id'=>1,'source'=>'tenant_design','line_styles'=>$lineStyles];
$before=$contactPdo->queryCount;$css=(new App\Tenancy\TenantOfferPdfLayout())->build($captured)['css'];
contactRoleAssert(str_contains($css,'border-top:0.35mm solid #82BC21')&&str_contains($css,'border-bottom:0.35mm solid #82BC21 !important'),'Frozen style missing');
contactRoleAssert($contactPdo->queryCount===$before,'Frozen CSS queried live database');
$pdf=new App\Pdf\SimplePdf();Lines::native($pdf,$lineStyles,'01',15,15,100);Lines::native($pdf,$lineStyles,'01',15,15,200);
file_put_contents($out.'/native-lines.pdf',$pdf->output());
echo "PASS: real PDF cover and block lines, independently configurable types, annual isolation, validation and frozen rendering.\n";
