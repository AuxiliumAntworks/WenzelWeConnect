<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_settings_parity_test.php';
use App\Tenancy\TenantOfferPdfPaymentTerms as Captured;
use App\Services\OfferPaymentTermsService as Terms;

$pdo=$contactPdo;
$pdo->query('ALTER TABLE offers ADD tenant_id INTEGER');
$pdo->exec('UPDATE offers SET tenant_id=7 WHERE id=10');
$pdo->exec('UPDATE offers SET tenant_id=9,customer_id=10 WHERE id=11');
$pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,payment_terms_days INTEGER,invoice_cycle TEXT,PRIMARY KEY(tenant_id,customer_id))');
$pdo->exec('CREATE TABLE customer_tenant_discount_tiers(tenant_id INTEGER,customer_id INTEGER,sort_order INTEGER,days INTEGER,discount_percent REAL)');
$pdo->exec('CREATE TABLE tenant_customer_defaults(tenant_id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER,use_base INTEGER)');
$pdo->exec('CREATE TABLE customer_default_base(id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER)');
$pdo->exec("INSERT INTO customer_default_base VALUES(1,30,30,1);INSERT INTO tenant_customer_defaults VALUES(7,45,60,1,0),(9,90,120,1,0);INSERT INTO customer_tenant_relations VALUES(7,10,21,'14'),(9,10,100,'FREMD');INSERT INTO customer_tenant_discount_tiers VALUES(7,10,10,7,2),(9,10,10,9,8)");
$stand['content']['offer_block_instances']=[['id'=>20,'offer_id'=>10,'block_code'=>'terms.conditions','title'=>'Offertbedingungen','content'=>'Prüftext','data_json'=>'{}']];
$stand['structure']=(new App\Tenancy\TenantOfferPdfStructure())->build($stand);
$capture=static function(array $s)use($pdo):array{$pdo->beginTransaction();try{return (new Captured())->capture($pdo,$s);}finally{$pdo->rollBack();}};
$check=static function()use(&$stand,$capture,$pdo):array{
 $got=$capture($stand);$old=Terms::snapshot($pdo,10);contactRoleAssert($got['values']===$old,'Captured payment content differs from existing resolver');return $got;
};
$stand['payment_terms']=$check();
contactRoleAssert($stand['payment_terms']['values']['payment_terms_text']==='2 % Skonto in 7 Tagen, netto 21 Tage','Customer override lost');
$expected=$stand['payment_terms'];
$pdo->exec("UPDATE customer_tenant_relations SET payment_terms_days=1000 WHERE tenant_id=9");
contactRoleAssert($capture($stand)===$expected,'Foreign tenant affected Wenzel terms');
foreach(['tenant_id','offer_id','customer_id'] as $id){$bad=$stand;$bad['payment_terms'][$id]=999;try{(new Captured())->values($bad);throw new RuntimeException('Foreign captured identity accepted');}catch(DomainException){}}
$bad=$stand;$bad['tenant_id']=9;$bad['design']['tenant_id']=9;$bad['content']['offer']['tenant_id']=9;
try{$capture($bad);throw new RuntimeException('Wrong offer tenant accepted');}catch(DomainException){}
try{(new Captured())->capture($pdo,$stand);throw new RuntimeException('No transaction accepted');}catch(LogicException){}
$pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days=NULL WHERE tenant_id=7');
contactRoleAssert($check()['values']['payment_terms_text']==='2 % Skonto in 7 Tagen','Tiers-only customer acquired default net days');
$pdo->exec('DELETE FROM customer_tenant_discount_tiers WHERE tenant_id=7');
contactRoleAssert($check()['values']['payment_terms_text']==='netto 45 Tage','Tenant default missing');
$pdo->exec("UPDATE customer_tenant_relations SET payment_terms_days=0,invoice_cycle='nach Vereinbarung' WHERE tenant_id=7");
$zero=$check();contactRoleAssert($zero['values']['payment_terms_text']==='netto 0 Tage'&&$zero['values']['invoice_cycle_text']==='nach Vereinbarung','Explicit zero/free invoice cycle changed');
$pdo->exec("UPDATE customer_tenant_relations SET invoice_cycle='' WHERE tenant_id=7");contactRoleAssert($check()['values']['invoice_cycle_text']==='alle 60 Tage','Tenant invoice fallback missing');
$pdo->exec('DELETE FROM customer_tenant_relations WHERE tenant_id=7');contactRoleAssert($check()['values']['payment_terms_text']==='netto 45 Tage','Absent relation used shared legacy customer terms');
$pdo->exec('UPDATE tenant_customer_defaults SET use_base=1 WHERE tenant_id=7');contactRoleAssert($check()['values']['payment_terms_text']==='netto 30 Tage','Shared base inheritance changed');
$stand['payment_terms']=$check();
$values=$stand['payment_terms']['values'];
foreach(['plain'=>'Prüftext','empty'=>'','editor'=>json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Prüftext']]]]),'single'=>'Prüftext {offer.customer_payment_terms}','double'=>'Prüftext {{offer.payment_terms_content}}'] as $name=>$content){
 $test=$stand;$test['content']['offer_block_instances'][0]['content']=$content;
 $before=$pdo->queryCount;$body=(new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'];
 contactRoleAssert($pdo->queryCount===$before,'Payment composition made live reads');
 $source=Terms::contentWithCustomerPaymentTerms(trim($content),['block_code'=>'terms.conditions']);
 $legacy=App\Views\OfferContentRenderer::applyTextAlign(App\Views\OfferContentRenderer::htmlForPdf($source,$offer,10,null,10,null),'left');
 contactRoleAssert(str_contains($body,$legacy),'Payment text/paragraph differs: '.$name);
 contactRoleAssert(substr_count($body,'Kundenspezifische Zahlungsbedingungen:')===1,'Payment paragraph duplicated: '.$name);
}
foreach(['offer.payment_terms_content'=>'content','offer.customer_payment_terms'=>'content','customer.payment_terms'=>'payment_terms_text','customer.invoice_cycle'=>'invoice_cycle_text'] as $key=>$field){
 foreach(['{'.$key.'}','{{'.$key.'}}'] as $token){$got=(new App\Tenancy\TenantOfferPdfText())->render($token,$stand);contactRoleAssert($got===nl2br(e($values[$field])),'Payment variable differs: '.$token);}
}
$evil=$stand;$evil['payment_terms']['values']['invoice_cycle_text']='<script>alert(1)</script>&';
$safe=(new App\Tenancy\TenantOfferPdfText())->render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{customer.invoice_cycle}']]]]),$evil);
contactRoleAssert(!str_contains($safe,'<script>')&&str_contains($safe,'&lt;script&gt;'),'Payment variable introduced active HTML');
// Daily-price rule uses the same captured block classification as the existing path.
$pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=10');
logisticsTestBlock(4500,'freight.spot',[],0,10);$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
$daily=$stand;$daily['structure']['blocks']=[['id'=>4500,'offer_id'=>10,'block_id'=>45,'block_code'=>'freight.spot','is_enabled'=>1]];
$day=$capture($daily);contactRoleAssert($day['values']===Terms::snapshot($pdo,10)&&$day['values']['invoice_cycle_text']==='','Pure daily price retained invoice cycle');
logisticsTestBlock(4501,'custom.table',[],0,10);
$daily['structure']['blocks'][]=['id'=>4501,'offer_id'=>10,'block_code'=>'custom.table','title'=>'Transport','is_enabled'=>1];
contactRoleAssert($capture($daily)['values']===Terms::snapshot($pdo,10)&&$capture($daily)['values']['invoice_cycle_text']!=='','Mixed offer lost invoice cycle');
$foreign=$stand;$foreign['tenant_id']=9;$foreign['offer_id']=11;$foreign['design']['tenant_id']=9;$foreign['content']['offer']['tenant_id']=9;$foreign['content']['offer']['id']=11;$foreign['structure']['blocks']=[];
$foreignTerms=$capture($foreign);contactRoleAssert($foreignTerms['values']['invoice_cycle_text']==='FREMD'&&str_contains($foreignTerms['values']['payment_terms_text'],'1000'),'Other tenant did not receive own same-customer conditions');
$before=$pdo->queryCount;$oldRendered=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html'];
$pdo->exec('UPDATE customer_default_base SET payment_terms_days=88');
contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($stand)['body_html']===$oldRendered,'Captured payment stand mutated after defaults changed');
contactRoleAssert($capture($stand)!==$stand['payment_terms'],'Next capture missed changed conditions');
if($output){
 foreach(['plain','editor','long'] as $variant){
  $sample=$variant==='plain'?'Verbindliche Bedingungen.':json_encode(['blocks'=>array_fill(0,$variant==='long'?85:1,['type'=>'paragraph','data'=>['text'=>'Bestehender Bedingungstext mit unverändertem Umbruch und Zahlungsangaben am Ende.']])]);
  $current=$stand;$current['payment_terms']=$capture($stand);$current['content']['offer_block_instances'][0]['content']=$sample;
  $body=(new App\Tenancy\TenantOfferPdfDocument())->compose($current)['body_html'];
  preg_match('~<div class="offer-text-block offer-terms-block"[^>]*>.*?</div>~s',$body,$match);contactRoleAssert(isset($match[0]),'Terms wrapper missing');
  $font=App\Tenancy\TenantOfferPdfSettings::termsFontSize($current);
  $html=App\Views\OfferContentRenderer::htmlForPdf(Terms::contentWithCustomerPaymentTerms($sample,['block_code'=>'terms.conditions']),$offer,10,null,$font,null);
  $old=App\Views\OfferContentRenderer::wrapHtmlBlock(App\Views\OfferContentRenderer::applyTextAlign($html,'left'),'offer-text-block offer-terms-block','text-align:left;font-size:'.number_format($font,2,'.','').'pt;');
  contactRoleAssert($old===$match[0],'Complete payment terms section HTML differs: '.$variant);
  foreach(['legacy'=>$old,'tenant'=>$match[0]] as $kind=>$html){
   $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-payment-parity','default_font'=>'dejavusans']);$pdf->WriteHTML($layout['css'],Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($html,Mpdf\HTMLParserMode::HTML_BODY);file_put_contents($output.'/payment-'.$variant.'-'.$kind.'.pdf',$pdf->Output('','S'));
  }
 }
}
echo "PASS captured payment terms: existing content/fallbacks, customer/tenant isolation, plain/editor/aliases, immutable capture, escaping and zero render reads.\n";
