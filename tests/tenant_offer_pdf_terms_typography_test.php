<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
require __DIR__.'/support/tenant_offer_pdf_list_fixture.php';
// Reference settings fixture and isolated SQL capture receive the same explicit values.
$fontCase=$argv[2]??'small';
$fontValues=['small'=>'7,25','large'=>'16','blank'=>'','zero'=>'0','minimum'=>'2','maximum'=>'25'];
if(!array_key_exists($fontCase,$fontValues))throw new RuntimeException('Unknown font case');
$settingsPdo=new ContactTestPdo();
$GLOBALS['blockDataTestSettings']['pdf_font_size_base']='11';
$GLOBALS['blockDataTestSettings']['pdf_font_size_offer_terms']=$fontValues[$fontCase];
$settingsPdo->exec("CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER);CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT);INSERT INTO app_tenants VALUES(7,'wenzel'),(9,'other');CREATE TABLE design_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT)");
$q=$settingsPdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');$q->execute(['pdf_font_size_base','11']);$q->execute(['pdf_font_size_offer_terms',$fontValues[$fontCase]]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$settingsPdo);
$settingsPdo->beginTransaction();$stand['pdf_settings']=(new App\Tenancy\TenantOfferPdfSettings())->capture($settingsPdo,7);$settingsPdo->rollBack();
$expected=App\Services\OfferPdfSettingsService::termsFontSize();
$font=App\Tenancy\TenantOfferPdfSettings::termsFontSize($stand);
contactRoleAssert($font===$expected,'Terms font limits/fallback/comma semantics changed');
contactRoleAssert(App\Tenancy\TenantOfferPdfSettings::termsFontSize($other)===null,'Wenzel terms font leaked');
// The legacy content formatter needs the existing offer fixture for variables/signature context.
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$contactPdo);
$content=json_encode(['blocks'=>[
 ['type'=>'paragraph','data'=>['text'=>'Die folgenden Bedingungen gelten für dieses synthetische Muster.']],
 ['type'=>'list','data'=>['style'=>'unordered','items'=>['Erste Bedingung mit längerem Text zur Prüfung des Zeilenumbruchs bei verschiedener Schriftgröße.','Zweite Bedingung.']]],
 ['type'=>'paragraph','data'=>['text'=>'Abschließende Erläuterung.']]
]],JSON_UNESCAPED_UNICODE);
$listFixture=listIconTestFixture($stand,$content);
$legacy=App\Views\OfferContentRenderer::htmlForPdf($content,$offer,10,3.2,$expected,null);
$before=$contactPdo->queryCount;
$tenant=(new App\Tenancy\TenantOfferPdfRichText())->render($content,$stand,$font);
contactRoleAssert($contactPdo->queryCount===$before,'Terms rendering read live settings');
// This test checks typography. Full symbol capture and visual parity have dedicated list tests.
$size=number_format($font,2,'.','').'pt';
foreach([$legacy,$tenant] as $listHtml){
 contactRoleAssert(str_contains($listHtml,'font-size:'.$size),'Unordered list lost the requested terms font');
 contactRoleAssert(substr_count($listHtml,'Erste Bedingung')===1&&substr_count($listHtml,'Zweite Bedingung')===1,'List item text changed');
}
// Exact component comparison uses ordered lists, whose output has no branding asset.
$ordered=json_decode($content,true);$ordered['blocks'][1]['data']['style']='ordered';
$content=json_encode($ordered,JSON_UNESCAPED_UNICODE);
$legacy=App\Views\OfferContentRenderer::htmlForPdf($content,$offer,10,3.2,$expected,null);
$tenant=(new App\Tenancy\TenantOfferPdfRichText())->render($content,$stand,$font);
contactRoleAssert($legacy===$tenant,'Terms paragraphs/ordered-list content differs from existing formatter');
$stand['content']['offer_block_instances']=[['id'=>20,'offer_id'=>10,'block_code'=>'terms.conditions','title'=>'Offertbedingungen','content'=>$content,'data_json'=>json_encode(['post_content'=>$content])]];
$stand['payment_terms']=['tenant_id'=>7,'offer_id'=>10,'customer_id'=>10,'values'=>App\Services\OfferPaymentTermsService::snapshot($contactPdo,10)];
$legacyMain=App\Views\OfferContentRenderer::htmlForPdf(App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms($content,['block_code'=>'terms.conditions']),$offer,10,3.2,$expected,null);
$before=$contactPdo->queryCount;
$body=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
contactRoleAssert($contactPdo->queryCount===$before,'Terms composition read live structure rules');
$style='text-align:left;font-size:'.number_format($font,2,'.','').'pt;';
$aligned=App\Views\OfferContentRenderer::applyTextAlign($legacy,'left');
$main=App\Views\OfferContentRenderer::wrapHtmlBlock(App\Views\OfferContentRenderer::applyTextAlign($legacyMain,'left'),'offer-text-block offer-terms-block',$style);
$post=App\Views\OfferContentRenderer::wrapHtmlBlock($aligned,'offer-text-block offer-text-block-after offer-terms-block',$style);
contactRoleAssert(str_contains($body,$main)&&str_contains($body,$post),'Terms main/post typography not wired into composition');
$ordinary=$stand;$ordinary['content']['offer_block_instances'][0]['block_code']='custom.notes';$ordinary['content']['offer_block_instances'][0]['title']='Hinweise';$ordinary['content']['offer_block_instances'][0]['content']='Ein allgemeiner Hinweis.';$ordinary['content']['offer_block_instances'][0]['data_json']='{}';
contactRoleAssert(!str_contains((new App\Tenancy\TenantOfferPdfDocument())->compose($ordinary)['body_html'],'offer-terms-block'),'Ordinary block changed to terms typography');
if($output){
 // Extract both actual tenant wrappers from composition, including post-content.
 preg_match_all('~<div class="offer-text-block[^\"]*offer-terms-block"[^>]*>.*?</div>~s',$body,$matches);
 contactRoleAssert(count($matches[0])===2,'Expected main and post terms wrappers');
 foreach(['legacy'=>$main.$post,'tenant'=>implode('',$matches[0])] as $kind=>$html){
  $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-terms-font','default_font'=>'dejavusans','default_font_size'=>11]);
  $pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML('<h3>Offertbedingungen – synthetischer Schriftvergleich</h3>'.$html,Mpdf\HTMLParserMode::HTML_BODY);
  file_put_contents($output.'/terms-'.$fontCase.'-'.$kind.'.pdf',$pdf->Output('','S'));
 }
}
echo 'PASS terms '.$fontCase.': text/ordered-list/main/post parity, unordered font only, captured settings, bounds and tenant separation.'.PHP_EOL;
