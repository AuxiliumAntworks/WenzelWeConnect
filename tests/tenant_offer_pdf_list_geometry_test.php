<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
require __DIR__.'/support/tenant_offer_pdf_list_fixture.php';
use App\Tenancy\TenantOfferPdfSettings as Captured;
use App\Services\OfferPdfSettingsService as Existing;
$fixtures=['defaults'=>[], 'custom'=>['5,25','1,75'], 'blank'=>['',''], 'zero'=>['0','0'], 'negative'=>['-4','-3'], 'bounds'=>['30','25'], 'fallback'=>['4,5','0'], 'inactive'=>['8','9']];
$listCase=$argv[2]??'custom';if(!array_key_exists($listCase,$fixtures))throw new RuntimeException('Unknown geometry case');
$settingsPdo=new ContactTestPdo();$settingsPdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT);INSERT INTO app_tenants VALUES(7,'wenzel'),(9,'other');CREATE TABLE offer_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INTEGER);CREATE TABLE design_settings(setting_key TEXT PRIMARY KEY,setting_value TEXT)");
$GLOBALS['blockDataTestSettings']=[];
foreach(['pdf_list_icon_size_mm','pdf_terms_list_icon_size_mm'] as $i=>$key){
 if(!isset($fixtures[$listCase][$i]))continue;
 $value=$fixtures[$listCase][$i];$q=$settingsPdo->prepare('INSERT INTO offer_settings VALUES(?,?,?)');$q->execute([$key,$value,$listCase==='inactive'?0:1]);
 // Real SettingsReader returns its default for an explicitly empty value.
 if($listCase!=='inactive'&&$value!=='')$GLOBALS['blockDataTestSettings'][$key]=$value;
}
$settingsPdo->beginTransaction();$stand['pdf_settings']=(new Captured())->capture($settingsPdo,7);$other['pdf_settings']=(new Captured())->capture($settingsPdo,9);$settingsPdo->rollBack();
$general=Captured::listIconSize($stand);$terms=Captured::listIconSize($stand,true);
contactRoleAssert($general===Existing::listIconSizeMm()&&$terms===Existing::termsListIconSizeMm(),'List size/fallback differs from existing settings');
contactRoleAssert(Captured::listIconSize($other)===3.2&&Captured::listIconSize($other,true)===3.2,'Wenzel list geometry leaked');
$content=json_encode(['blocks'=>[['type'=>'list','data'=>['style'=>'unordered','items'=>['Erster längerer Listenpunkt für den Vergleich von Texteinzug, Zellabstand und Zeilenumbruch.','Zweiter Listenpunkt.']]]]],JSON_UNESCAPED_UNICODE);
$stand['payment_terms']=['tenant_id'=>7,'offer_id'=>10,'customer_id'=>10,'values'=>App\Services\OfferPaymentTermsService::snapshot($contactPdo,10)];
$fixture=listIconTestFixture($stand,$content);
// Resolve the legacy asset source to this synthetic local image; production assets are never modified.
$geometry=static function(string $html):array{preg_match_all('~<(?:table|td)\b[^>]*style="([^"]*)"~',$html,$m);return $m[1];};
$rendered=[];
foreach(['general'=>$general,'terms'=>$terms] as $kind=>$size){
 $test=$stand;$font=$kind==='terms'?Captured::termsFontSize($test):null;
 $code=$kind==='terms'?'terms.conditions':'custom.notes';
 $test['content']['offer_block_instances']=[['id'=>20,'offer_id'=>10,'block_code'=>$code,'title'=>$kind==='terms'?'Offertbedingungen':'Hinweise','content'=>$content,'data_json'=>json_encode(['post_content'=>$content])]];
 $old=App\Views\OfferContentRenderer::htmlForPdf($content,$offer,10,$size,$font,null);
 $old=str_replace(e(editorjs_default_unordered_list_icon_src()),e($fixture['root'].'/'.$fixture['path']),$old);
 $before=$contactPdo->queryCount;$new=(new App\Tenancy\TenantOfferPdfRichText())->render($content,$test,$font,$size);$body=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
 contactRoleAssert($contactPdo->queryCount===$before,'List rendering read current settings');
 contactRoleAssert($geometry($old)===$geometry($new),'Table/list geometry differs from existing helper');
 contactRoleAssert(substr_count($body,'width:'.number_format($size+2.3,2,'.','').'mm;')===4,'Main/post geometry not applied');
 contactRoleAssert(str_contains($new,'height:'.number_format($size,2,'.','').'mm;'),'Symbol box height/width lost');
 $source=(new App\Tenancy\TenantOfferPdfListIcon())->source($stand);
 contactRoleAssert(str_replace(e($source),e($fixture['root'].'/'.$fixture['path']),$new)===$old,'List content/geometry differs beyond captured image transport');
 $rendered[$kind]=['legacy'=>$old,'tenant'=>$new];
}
if($output){
 foreach(['legacy','tenant'] as $renderer){
  $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-list-geometry','default_font'=>'dejavusans']);$pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML('<h3>Allgemeine Liste</h3>'.$rendered['general'][$renderer].'<h3>Bedingungsliste</h3>'.$rendered['terms'][$renderer]);file_put_contents($output.'/list-geometry-'.$listCase.'-'.$renderer.'.pdf',$pdf->Output('','S'));
 }
}
echo 'PASS list geometry '.$listCase.': existing sizes, comma/fallback/bounds, main/post table geometry, isolated settings; complete HTML parity except local path vs captured image bytes.'.PHP_EOL;
