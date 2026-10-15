<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\PdfLineStyleService as Lines;
$out=getenv('WECONNECT_ALL_LINES_OUTPUT')?:sys_get_temp_dir().'/weconnect-all-lines';
if(!is_dir($out))mkdir($out,0700,true);
$views=new App\Views\ViewRenderer();
$longRows=pdfGenerationTestRows();
$longRows['blocks'][2]['title']='Konditionen für grenzüberschreitende Transporte, Lagerlogistik und ergänzende Leistungen mit ausführlicher Bausteinüberschrift';
$html=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$longRows,$settings,null);
preg_match_all('/<h3 class="pdf-block-title">.*?<\/h3>/s',$html,$matches);
contactRoleAssert(count($matches[0])===2,'Both main block titles must be marked');
$logistics=$views->render('offers/logistics/section-pdf',['keepTogether'=>false,'showTitle'=>true,'sectionTitle'=>'1.1 Frachtkosten','inner'=>'<p>Logistikinhalt unverändert.</p>']);
$contacts=$views->render('offers/contact/group-pdf',['renderedSections'=>[['title'=>'2.1 Ansprechpartner','html'=>'<p>Kontaktinhalt unverändert.</p>']]]);
$body=implode('<p>Hauptbausteininhalt unverändert.</p>',$matches[0]).$logistics.$contacts.'<h3>Freie Zwischenüberschrift</h3><p>Keine Bausteinüberschrift.</p>';
foreach(['daily','annual'] as $kind)foreach(['before','historical','after','custom'] as $case){
 $values=Lines::values($case==='custom'?['pdf_line_02_color'=>'#AA2200','pdf_line_02_width_mm'=>'0.7']:[]);
 $s=$settings+['pdf_template_kind'=>$kind,'block_lines_all'=>$case!=='before','block_lines_subheadings_only'=>in_array($case,['after','custom'],true),'line_styles'=>$values,'cover_layout'=>['metadata_line_style'=>$kind==='daily'?'01':'legacy','block_line_style'=>$case==='before'?'legacy':'02']];
 $css=App\Views\OfferPdfDocumentRenderer::styles($s);
 $pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','margin_top'=>20,'margin_left'=>15,'margin_right'=>15]);
 $pdf->WriteHTML($css,Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($body);
 file_put_contents($out.'/'.$kind.'-'.$case.'.pdf',$pdf->Output('','S'));
}
$old=$stand;unset($old['sha256']);
$new=$old;$new['pdf_settings']=['tenant_id'=>1,'source'=>'tenant_design','line_styles'=>Lines::values(),'block_lines_all'=>true];
$corrected=$new;$corrected['pdf_settings']['block_lines_subheadings_only']=true;
$count=$contactPdo->queryCount;
$oldDoc=(new App\Tenancy\TenantOfferPdfDocument())->compose($old);
$newDoc=(new App\Tenancy\TenantOfferPdfDocument())->compose($new);
$correctedDoc=(new App\Tenancy\TenantOfferPdfDocument())->compose($corrected);
contactRoleAssert(!str_contains($correctedDoc['css'],'.pdf-block-title'),'Corrected stand still underlines main headings');
contactRoleAssert(str_contains($correctedDoc['css'],'.pdf-contact-block-heading{border-bottom:0.35mm solid #82BC21'),'Corrected stand lost subheading line style');
contactRoleAssert($correctedDoc['body_html']===$newDoc['body_html'],'Subheading correction changed content/structure');
contactRoleAssert($count===$contactPdo->queryCount,'Captured headings read live settings');
contactRoleAssert(!str_contains($oldDoc['css'],'.pdf-block-title'),'Historical stand gained heading strokes');
contactRoleAssert(str_contains($newDoc['css'],'.pdf-block-title')&&substr_count($newDoc['body_html'],'class="pdf-block-title"')===2,'Captured main headings missing');
contactRoleAssert($oldDoc['body_html']===$newDoc['body_html'],'Heading content/structure changed');
$css=App\Views\OfferPdfDocumentRenderer::styles($settings+['block_lines_all'=>true,'cover_layout'=>['block_line_style'=>'legacy']]);
contactRoleAssert(!str_contains($css,'.pdf-block-title'),'Explicit legacy assignment lost');
$css=App\Views\OfferPdfDocumentRenderer::styles($settings+['block_lines_all'=>true]);
contactRoleAssert(str_contains($css,'.pdf-block-title'),'Template-less/new offers did not default to 02');
foreach(['daily','annual'] as $kind){
 $current=App\Views\OfferPdfDocumentRenderer::styles($settings+['pdf_template_kind'=>$kind,'block_lines_all'=>true,'block_lines_subheadings_only'=>true]);
 contactRoleAssert(!str_contains($current,'.pdf-block-title'),'Current default underlines main headings');
 contactRoleAssert(str_contains($current,'.pdf-contact-block-heading{border-bottom:0.35mm solid #82BC21'),'Current default lost subheading line');
}
echo "PASS: subheadings only for both templates, both historical versions preserved, unchanged content, no live reads and configurable defaults.\n";
