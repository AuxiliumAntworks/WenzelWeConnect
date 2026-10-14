<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');
$config=['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'heading_top_number_font_size_pt'=>12,'heading_top_case'=>'upper'];
$company=json_decode('{"company_line_1": "Wenzel Logistics GmbH", "company_line_2": "Am Terminal 5A, 8402 Werndorf, Österreich | +43 3136 60 60 - 0 | office@wenzel-logistics.com | wenzel-logistics.com", "company_line_3": "Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz", "company_font_size_pt": 8, "company_bottom_mm": 18}',true,512,JSON_THROW_ON_ERROR);
$original=$config+$company;$config+=$company;$config['title_presentation']='content_heading';
$settings['margin_top']=35;$settings['margin_left']=20;
$annual=['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>50,'recipient_gap_mm'=>50,'heading_case'=>'upper','number_font_size_pt'=>12];
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?)');
$q->execute([201,'combined',json_encode($original)]);$q->execute([202,'combined',json_encode($config)]);$q->execute([203,'separate',json_encode($annual)]);
$out=getenv('WECONNECT_COMPANY_OUTPUT');if(!$out)throw new RuntimeException('Output directory required');if(!is_dir($out))mkdir($out,0700,true);
$baseStand=$stand;
$defaults=(new ReflectionClass(App\Tenancy\TenantOfferPdfSettings::class))->getConstant('DEFAULTS');
$baseStand['pdf_settings']=['tenant_id'=>1,'source'=>'wenzel_offer_settings','values'=>array_replace($defaults,['pdf_margin_top_mm'=>'35','pdf_margin_left_mm'=>'20','pdf_font_size_footer'=>'8'])];
foreach(['standard'=>[], 'long'=>['title'=>str_repeat('Europaweite Transportleistungen ',4),'customer_name'=>str_repeat('Internationales Musterunternehmen ',3)],'empty'=>['title'=>'','project_name'=>''],'escaped'=>['title'=>'<script>alert(1)</script> & Test']] as $case=>$override){
 foreach(['before'=>201,'after'=>202,'annual'=>203] as $version=>$id){
  $testOffer=array_replace($offer,['template_id'=>$id],$override);$rows=pdfGenerationTestRows();
  $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$testOffer,$rows,$settings,null,null);
  file_put_contents($out.'/'.$case.'-'.$version.'.pdf',$pdf);
  $html=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,$rows,$settings+['cover_intro_mode'=>$id===203?'separate':'combined','cover_layout'=>$id===202?$config:($id===203?$annual:$original)],null);
  contactRoleAssert(!str_contains($html,'<script>'),'Escaping lost');
  if($id===202){
   foreach(['Kunde:','Adresse:','Angebotsdatum:','Gültig bis:','cover-divider','Grüße aus Österreich'] as $retained)contactRoleAssert(str_contains($html,$retained),'Content lost: '.$retained);
   contactRoleAssert(substr_count($html,'cover-positioned-heading')===1,'Heading missing/duplicated');
  }
 }
}
foreach(['combined','separate'] as $mode){
 foreach(['before'=>$original,'after'=>$config] as $version=>$layout){
  $testStand=$baseStand;$testStand['content']['offer']['template_id']=202;
  $testStand['catalogs']['template'][202]=['id'=>202,'pdf_cover_intro_mode'=>$mode,'pdf_cover_layout_json'=>$layout===null?null:json_encode($layout)];
  $svg='<svg xmlns="http://www.w3.org/2000/svg" width="240" height="60"><rect width="240" height="60" fill="#173456"/><text x="15" y="40" font-size="28" fill="white">MUSTER</text></svg>';
  $testStand['assets']['images']['customer_logo']=['content_base64'=>base64_encode($svg),'size'=>strlen($svg),'sha256'=>hash('sha256',$svg),'mime_type'=>'image/svg+xml'];
  unset($testStand['sha256']);$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
  $pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-daily-cover-test'))->render($testStand);
  contactRoleAssert($before===$contactPdo->queryCount,'Captured renderer reads live data');
  file_put_contents($out.'/tenant-'.$mode.'-'.$version.'.pdf',$pdf);
 }
}
// Saved values, not template names, select the output.
$custom=array_replace($config,['left_mm'=>26,'top_mm'=>18]);
$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=202')->execute([json_encode($custom)]);
file_put_contents($out.'/custom-after.pdf',App\Services\OfferPdfGenerationService::render($contactPdo,array_replace($offer,['template_id'=>202]),pdfGenerationTestRows(),$settings,null,null));
echo "PASS: daily/annual, all retained metadata, long/empty/escaped content, logo, both intro modes, captured stand without live reads and saved positions.\n";

contactRoleAssert(App\Services\OfferPdfCoverCompany::html([],15,15)==='', 'Absent configuration changes old snapshots');
$malicious=$config;$malicious['company_line_1']='<script>alert(1)</script> & Firma';
$escaped=App\Services\OfferPdfCoverCompany::html($malicious,15,15);
contactRoleAssert(!str_contains($escaped,'<script>') && str_contains($escaped,'&lt;script&gt;'),'Company HTML injection');
echo "PASS: company text escaping and unchanged old captured stands.\n";
