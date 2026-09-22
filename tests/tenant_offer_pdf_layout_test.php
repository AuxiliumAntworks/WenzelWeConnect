<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function layoutAssert(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
$values=App\Tenancy\TenantDesignCatalog::defaults();
$values['pdf_footer_left_template']='{{offer_number}} / {customer_name} / {datum}';
$values['pdf_footer_accent_color']='#245A81';$values['pdf_footer_dark_color']='#304050';
$values['pdf_header_text']='Synthetischer Layouttest <Mandant A>';
$stand=['tenant_id'=>1,'offer_id'=>7,'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'offer_number'=>'TEST-007','offer_date'=>'2026-09-22']],
 'design'=>['tenant_id'=>1,'values'=>$values],'parties'=>['recipient'=>['id'=>9,'name'=>'Muster & Partner <Test>']]];
$adapter=new App\Tenancy\TenantOfferPdfLayout();$layout=$adapter->build($stand);
layoutAssert(str_contains($layout['css'],'body { font-family: Helvetica'),'Stylesheet missing');
layoutAssert(str_contains($layout['footer_html'],'TEST-007 / Muster &amp; Partner &lt;Test&gt; / 22.09.2026'),'Footer tokens/escaping wrong');
layoutAssert(str_contains($layout['footer_html'],'solid #245A81')&&str_contains($layout['footer_html'],'color:#304050'),'Tenant footer colors ignored');
layoutAssert(str_contains($layout['footer_html'],'{PAGENO}'),'Page token changed');
layoutAssert(!str_contains($layout['header_html'],'<Mandant A>'),'Header not escaped');
$other=$stand;$other['tenant_id']=2;$other['content']['offer']['tenant_id']=2;$other['design']['tenant_id']=2;
$other['design']['values']['pdf_font_size_base']='14';$other['design']['values']['pdf_footer_accent_color']='#AA3355';
layoutAssert(str_contains($adapter->build($other)['css'],'font-size: 14pt'),'Second tenant ignored');
layoutAssert($adapter->build($stand)===$layout,'Tenant state leaked between renders');
$blank=$stand;$blank['design']['values']['pdf_footer_left_template']='';$blank['content']['offer']['offer_date']='';
layoutAssert(!str_contains($adapter->build($blank)['footer_html'],'TEST-007'),'Blank footer fell back to global text');
foreach(['tenant','recipient','date','design'] as $case){
 $bad=$stand;
 if($case==='tenant')$bad['tenant_id']=2;
 if($case==='recipient')$bad['parties']['recipient']['id']=99;
 if($case==='date')$bad['content']['offer']['offer_date']='2026-02-30';
 if($case==='design')unset($bad['design']['values']['pdf_font_family']);
 try{$adapter->build($bad);throw new RuntimeException('Invalid stand accepted: '.$case);}catch(DomainException|InvalidArgumentException){}
}
// Optional synthetic visual fixture, never an operational offer or archive.
if($path=getenv('TENANT_LAYOUT_TEST_PDF')){
 $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-mpdf','default_font'=>'helvetica','margin_top'=>25,'margin_bottom'=>25]);
 $pdf->SetHTMLHeader($layout['header_html']);$pdf->SetHTMLFooter($layout['footer_html']);
 $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);
 $pdf->WriteHTML('<h1>Layoutprüfung</h1><p>Synthetische Testdaten – kein versandfähiges Angebot.</p><h2>Mandant A</h2><p>Umlaute: Ä Ö Ü ä ö ü ß. Sonderzeichen: &amp; &lt; &gt;.</p><table class="data"><tr><th>Leistung</th><th>Wert</th></tr><tr><td>Beispielposition</td><td>1.234,56 EUR</td></tr></table>');
 $pdf->AddPage();$pdf->WriteHTML('<h2>Fortsetzung</h2><p>Fußzeile und Seitenzählung stammen aus dem geprüften Layout.</p>');
 $pdf->Output($path,'F');
}
echo "Tenant PDF layout: isolated design, deterministic output, blank values, escaping, invalid stands and emitted stylesheet passed.\n";
