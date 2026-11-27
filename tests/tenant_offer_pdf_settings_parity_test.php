<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

// Each variant runs in a fresh PHP process so the legacy request-scoped settings cache is realistic.
$case=$argv[1]??'custom';
$cases=[
 'defaults'=>[],
 'custom'=>['pdf_margin_left_mm'=>'22','pdf_margin_right_mm'=>'11','pdf_margin_top_mm'=>'28','pdf_margin_bottom_mm'=>'24','pdf_font_family'=>'DejaVu Sans','pdf_font_size_base'=>'11','pdf_font_size_description'=>'6,5','pdf_font_size_heading'=>'17','pdf_font_size_footer'=>'6,5','pdf_footer_accent_color'=>'#235789','pdf_freight_matrix_row_padding_mm'=>'3,25','pdf_footer_left_template'=>'{{angebotsnummer}} | {kunde} | {{datum}}'],
 'footer_off'=>['pdf_footer_enabled'=>'0'],
 'blank_footer'=>['pdf_footer_left_template'=>'   '],
 'fallback_footer'=>['pdf_font_size_footer'=>''],
 'blank_date'=>[],
 'toc_on'=>['pdf_toc_enabled'=>'1'],
 'letterhead_on'=>['pdf_use_letterhead'=>'1'],
 'letterhead_off'=>['pdf_use_letterhead'=>'0'],
];
if(!isset($cases[$case]))throw new RuntimeException('Unknown synthetic case');
$raw=$cases[$case];contactTestSettings($raw);
$contactPdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); INSERT INTO app_tenants VALUES(7,'wenzel'),(9,'other')");
$contactPdo->exec('CREATE TABLE design_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT)');
if($case==='fallback_footer')$contactPdo->exec("INSERT INTO design_settings VALUES('pdf_font_size_footer','9,25')");
$offer=pdfGenerationTestOffer(['contact_email'=>'ada@example.test','tenant_id'=>7,'offer_date'=>$case==='blank_date'?'':'2026-09-05']);
$rows=pdfGenerationTestRows();
$settings=[];
foreach(['left'=>15,'right'=>15,'top'=>20,'bottom'=>20] as $side=>$default)$settings['margin_'.$side]=(float)($raw['pdf_margin_'.$side.'_mm']??$default);
$settings+=['font_family'=>$raw['pdf_font_family']??'Helvetica','font_size_base'=>(float)($raw['pdf_font_size_base']??10),'font_size_heading'=>(float)($raw['pdf_font_size_heading']??16)];
App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
$design=App\Tenancy\TenantDesignCatalog::defaults();$design['pdf_font_size_base']='19';$design['pdf_header_text']='MUST NOT REPLACE WENZEL SETTINGS';
$blocks=$rows['blocks'];foreach($blocks as &$block){$block['config_json']=json_encode($block['config_json']);$block['sort_order']=$block['id'];}unset($block);
$stand=['tenant_id'=>7,'offer_id'=>10,'design'=>['tenant_id'=>7,'values'=>$design],
 'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
 'parties'=>['recipient'=>['id'=>10,'name'=>$offer['customer_name'],'name_addition'=>$offer['customer_name_addition'],'street'=>$offer['street'],'street_addition'=>$offer['street_addition'],'zip'=>$offer['zip'],'city'=>$offer['city'],'country_code'=>'AT'],
 'recipient_country_name'=>'Österreich','customer_contacts'=>[],'internal_contacts'=>[]],
 'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
 'content'=>['offer'=>$offer,'offer_block_instances'=>$blocks,'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]]];
foreach(App\Services\OfferCustomerContactService::forOffer($contactPdo,10) as $contact){
 $stand['parties']['customer_contacts'][(int)$contact['id']]=$contact;
 $stand['content']['offer_customer_contacts'][]=['offer_id'=>10,'customer_contact_id'=>(int)$contact['id'],'sort_order'=>count($stand['content']['offer_customer_contacts']??[])];
}
foreach(array_combine(['processor','sales'],App\Services\OfferPdfDataService::coverContacts($offer)) as $role=>$contact){
 if(!$contact)continue;
 $stand['parties']['internal_contacts'][(int)$contact['id']]=$contact;
 $stand['content']['offer_contact_assignments'][]=['contact_id'=>(int)$contact['id'],'assignment_role'=>$role,'show_on_pdf'=>1];
}
$capture=static function(int $tenant)use($contactPdo):array{
 $contactPdo->beginTransaction();try{return (new App\Tenancy\TenantOfferPdfSettings())->capture($contactPdo,$tenant);}finally{$contactPdo->rollBack();}
};
$stand['pdf_settings']=$capture(7);
$letterheadPath=null;
if(str_starts_with($case,'letterhead_')){
 $background=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-letterhead-fixture']);
 $background->WriteHTML('<div style="position:absolute;top:4mm;left:15mm;color:#235789;font-size:8pt">SYNTHETISCHES BRIEFPAPIER</div>');
 $bytes=$background->Output('','S');
 $letterheadPath=tempnam(sys_get_temp_dir(),'synthetic-letterhead-');file_put_contents($letterheadPath,$bytes);
 register_shutdown_function(static function()use($letterheadPath){if(is_file($letterheadPath))unlink($letterheadPath);});
 if($stand['pdf_settings']['values']['pdf_use_letterhead']==='1')$stand['assets']['letterhead']=['mime_type'=>'application/pdf','size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes)];
 else $letterheadPath=null;
}
if($case==='blank_date')$stand['date_fallback']=date('Y-m-d');
$layout=(new App\Tenancy\TenantOfferPdfLayout())->build($stand);
// Stand 26.11.2026: Der bisherige Weg ergänzt Deckblatt-/Linienwerte erst beim Rendern (OfferPdfGenerationService);
// der Mandantenweg legt sie im Layout ab. Verglichen werden die gemeinsamen Seiten-/Schriftwerte, das Ergebnis
// prüfen die PDF-Vergleiche unten (Seitenzahl) und der pixelgenaue Vergleich der Wenzel-Umschaltung.
contactRoleAssert(array_intersect_key($layout['settings'],$settings)===$settings,'Page/font settings differ from existing path');
contactRoleAssert($layout['css']===App\Views\OfferPdfDocumentRenderer::styles($layout['settings']),'Existing CSS contract changed');
contactRoleAssert($layout['footer_html']===App\Views\OfferPdfDocumentRenderer::footerHtml($offer),'Footer differs from existing path');
contactRoleAssert($layout['header_html']==='','Tenant-only header inserted into Wenzel PDF');
$legacyBody=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null);
$tenantBody=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
$cover=static fn(string $html):string=>explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html)[0];
contactRoleAssert($cover($legacyBody)===$cover($tenantBody),'Cover HTML/date differs (no date normalization allowed)');
$toc=App\Views\OfferPdfDocumentRenderer::tocHtml(App\Services\OfferPdfDocumentService::tocEntries($rows['blocks']));
contactRoleAssert(str_contains($tenantBody,$toc)===($case==='toc_on'),'TOC switch/content mismatch');
if($case==='toc_on')contactRoleAssert(preg_match('/<h3[^>]*>1 Leistungen/',$tenantBody,$tocHeading,PREG_OFFSET_CAPTURE)===1&&strpos($tenantBody,$toc)<$tocHeading[0][1],'TOC is not before ordinary blocks');
$stand['sha256']=hash('sha256',json_encode($stand,JSON_THROW_ON_ERROR));
$before=$contactPdo->queryCount;
$tenantPdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-settings-parity'))->render($stand);
contactRoleAssert($contactPdo->queryCount===$before,'Rendering made a live database query');
$legacyPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,$letterheadPath,null);
$output=getenv('WECONNECT_PDF_PARITY_OUTPUT')?:null;if($output&&!is_dir($output))mkdir($output,0700,true);
foreach(['legacy'=>$legacyPdf,'tenant'=>$tenantPdf] as $kind=>$pdf){
 $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-settings-reader']);
 contactRoleAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))===($case==='toc_on'?3:2),'Pagination differs');
 if($output)file_put_contents($output.'/'.$case.'-'.$kind.'.pdf',$pdf);
}
$other=$stand;unset($other['sha256']);$other['tenant_id']=9;$other['content']['offer']['tenant_id']=9;$other['design']['tenant_id']=9;$other['pdf_settings']=$capture(9);
$otherLayout=(new App\Tenancy\TenantOfferPdfLayout())->build($other);
contactRoleAssert($otherLayout['settings']['font_size_base']===19.0&&$otherLayout['settings']['margin_left']===15.0&&$otherLayout['header_html']!=='','Wenzel values leaked into another tenant');
contactRoleAssert(($other['pdf_settings']['tenant_id']??null)===9&&($other['pdf_settings']['source']??null)==='tenant_design'&&!isset($other['pdf_settings']['values']),'Foreign capture read Wenzel settings');
$bad=$stand;$bad['pdf_settings']['tenant_id']=9;
try{(new App\Tenancy\TenantOfferPdfLayout())->build($bad);throw new RuntimeException('Foreign settings accepted');}catch(DomainException){}
$initial=$stand['pdf_settings'];$contactPdo->exec("INSERT OR REPLACE INTO offer_settings(setting_key,setting_value,is_active) VALUES('pdf_margin_left_mm','31',1)");
contactRoleAssert($capture(7)!==$initial&&array_intersect_key($layout['settings'],$settings)===$settings,'Settings drift missed or frozen stand changed');
if($case==='fallback_footer'){
 $contactPdo->exec("UPDATE design_settings SET setting_value='0' WHERE setting_key='pdf_font_size_footer'");
 $zero=$stand;$zero['pdf_settings']=$capture(7);
 contactRoleAssert($zero['pdf_settings']['values']['pdf_font_size_footer']==='0','Zero footer size mistaken for missing legacy value');
 contactRoleAssert((new App\Tenancy\TenantOfferPdfLayout())->build($zero)['footer_html']===App\Views\OfferPdfDocumentRenderer::footerHtml($offer),'Legacy minimum footer size changed');
}
echo 'PASS '.$case.': existing cover, settings, CSS, footer, page count; no live render reads or cross-tenant fallback.'.PHP_EOL;
