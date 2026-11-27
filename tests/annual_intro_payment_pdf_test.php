<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfIntroLayout;
use App\Services\OfferPdfIntroPayment;
use App\Services\OfferPaymentTermsService;
$output=getenv('WECONNECT_PAYMENT_OUTPUT')?:sys_get_temp_dir().'/annual-intro-payment';
if(!is_dir($output))mkdir($output,0700,true);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
contactTestSettings(['pdf_font_size_footer'=>'8','pdf_toc_enabled'=>'0','customer_default_payment_terms_days'=>'45','customer_default_invoice_cycle_days'=>'30']);
$intro=OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>'grouped','title_display'=>'hide','sales_contact_display'=>'hide','text_divider'=>'line','payment_terms_position'=>'right','date_contact_gap_mm'=>6]);
$cover=App\Services\OfferPdfCoverLayout::values(['layout'=>'stacked']);
$contactPdo->prepare('INSERT INTO offer_templates VALUES(101,?,?,?,?)')->execute(['annual','separate',json_encode($cover),json_encode($intro)]);
$offer['template_id']=101;$offer['offer_number']='MUSTER-2026';$offer['title']='Jahresofferte';$offer['valid_from']='2027-01-01';$offer['valid_until']='2027-12-31';
$base=$stand;$rows=pdfGenerationTestRows();
$cases=['customer'=>[14,[],'netto 14 Tage'],'standard'=>[null,[],'netto 45 Tage'],'zero'=>[0,[],'netto 0 Tage'],'skonto'=>[21,[['days'=>7,'discount_percent'=>2]],'2 % Skonto in 7 Tagen, netto 21 Tage'],'skonto-only'=>[null,[['days'=>7,'discount_percent'=>2]],'2 % Skonto in 7 Tagen'],'long'=>[90,array_map(static fn($i)=>['days'=>$i,'discount_percent'=>10-$i/2],range(1,10)),null]];
$cases += ['daily-customer'=>[14,[],'netto 14 Tage'],'daily-standard'=>[null,[],'netto 45 Tage'],'daily-free'=>[0,[],'netto 0 Tage']];
foreach($cases as $case=>[$days,$tiers,$expected]) {
 $isDaily=str_starts_with($case,'daily-');
 if($isDaily){$contactPdo->exec('DELETE FROM offer_block_instances WHERE offer_id=10');logisticsTestBlock(4500,'freight.spot',[],0,10);$contactPdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');}
 $cycle=in_array($case,['standard','daily-standard'],true)?'':(in_array($case,['zero','daily-free'],true)?'nach Vereinbarung':'7');
 $contactPdo->prepare('UPDATE customers SET payment_terms_days=?,invoice_cycle=? WHERE id=10')->execute([$days,$cycle]);
 $contactPdo->exec('DELETE FROM customer_payment_discount_tiers');
 foreach($tiers as $i=>$tier)$contactPdo->prepare('INSERT INTO customer_payment_discount_tiers VALUES(?,10,?,?,?,NOW(),NOW())')->execute([$i+1,$i,$tier['days'],$tier['discount_percent']]);
 $values=OfferPaymentTermsService::snapshot($contactPdo,10);
 if($expected!==null)contactRoleAssert($values['payment_terms_text']===$expected,$case.' fallback/content');
 $s=$base;$s['content']['offer']=$offer+['tenant_id'=>1];
 $s['catalogs']['template'][101]=['id'=>101,'pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($cover),'pdf_intro_layout_json'=>json_encode($intro)];
 $s['payment_terms']=['tenant_id'=>1,'offer_id'=>10,'customer_id'=>(int)$offer['customer_id'],'values'=>$values];
 unset($s['sha256']);$s['sha256']=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));
 $count=$contactPdo->queryCount;
 $tenant=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/annual-payment'))->render($s);
 contactRoleAssert($contactPdo->queryCount===$count,'Live reads from captured payment data');
 file_put_contents($output.'/'.$case.'-tenant.pdf',$tenant);
 file_put_contents($output.'/'.$case.'-legacy.pdf',App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null));
 $native=new App\Pdf\SimplePdf();
 App\Services\OfferPdfIntroduction::native($native,$offer,$intro,$cover,15,16,[],'Guten Tag, Grüße aus Österreich.',false,null,'annual',null,null,OfferPdfIntroPayment::fromStand($s));
 file_put_contents($output.'/'.$case.'-native.pdf',$native->output());
 $expectedCycle=in_array($case,['standard','daily-standard'],true)?'alle 30 Tage':(in_array($case,['zero','daily-free'],true)?'nach Vereinbarung':'alle 7 Tage');
 if($isDaily){
  contactRoleAssert($values['daily_price']&&$values['invoice_cycle_text']===''&&!str_contains($values['content'],'Fakturenlauf'),'Existing daily terms changed');
  contactRoleAssert(OfferPdfIntroPayment::forOffer($contactPdo,$offer,$intro,'annual')===OfferPdfIntroPayment::fromStand($s),'Daily blocks annual introduction mismatch');
  contactRoleAssert(OfferPdfIntroPayment::forOffer($contactPdo,$offer,$intro,'daily')==='','Daily template acquired introduction payment');
 }
 contactRoleAssert(OfferPdfIntroPayment::fromStand($s)==="Zahlungsziel: ".$values['payment_terms_text']."\nFakturenlauf: ".$expectedCycle,'Labels and customer/default invoice cycle');
 $html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 contactRoleAssert(str_contains($html,'Zahlungsbedingungen:</div>')&&str_contains($html,htmlspecialchars($values['payment_terms_text'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'Introduction values missing');
 if($case==='customer') {
  // Snapshot stays fixed after live changes; identity mismatches must fail closed.
  $contactPdo->exec('UPDATE customers SET payment_terms_days=99 WHERE id=10');
  contactRoleAssert(OfferPdfIntroPayment::fromStand($s)==="Zahlungsziel: netto 14 Tage\nFakturenlauf: alle 7 Tage",'Snapshot reread customer');
  foreach(['tenant_id','offer_id','customer_id'] as $key){$bad=$s;$bad['payment_terms'][$key]++;try{OfferPdfIntroPayment::fromStand($bad);throw new RuntimeException('Foreign '.$key.' accepted');}catch(DomainException){}}
  $bad=$s;unset($bad['payment_terms']);try{OfferPdfIntroPayment::fromStand($bad);throw new RuntimeException('Missing capture accepted');}catch(DomainException){}
  $bad=$s;$bad['catalogs']['template'][101]['pdf_layout_key']='daily';contactRoleAssert(OfferPdfIntroPayment::fromStand($bad)==='','Daily template changed');
  $bad=$s;$bad['catalogs']['template'][101]['pdf_intro_layout_json']='{"layout":"metadata","contact_layout":"grouped"}';contactRoleAssert(OfferPdfIntroPayment::fromStand($bad)==='','Historical template changed');
  $escaped=$s;$escaped['payment_terms']['values']['payment_terms_text']='<script>alert("x")</script> & Kondition';
  $escapedHtml=(new App\Tenancy\TenantOfferPdfDocument())->compose($escaped)['body_html'];
  contactRoleAssert(!str_contains($escapedHtml,'<script>')&&str_contains($escapedHtml,'&lt;script&gt;'),'Payment text not escaped');
  file_put_contents($output.'/customer.html',$html);
 }
}
// Capture the pure-daily case through the authorized tenant snapshot path as well.
$contactPdo->query('ALTER TABLE offers ADD tenant_id INTEGER');
$contactPdo->exec("UPDATE offers SET tenant_id=1 WHERE id=10; CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT); INSERT INTO app_tenants VALUES(1,'wenzel'),(9,'other')");
$contactPdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INTEGER,customer_id INTEGER,payment_terms_days INTEGER,invoice_cycle TEXT,PRIMARY KEY(tenant_id,customer_id))');
$contactPdo->exec('CREATE TABLE customer_tenant_discount_tiers(tenant_id INTEGER,customer_id INTEGER,sort_order INTEGER,days INTEGER,discount_percent REAL)');
$contactPdo->exec('CREATE TABLE tenant_customer_defaults(tenant_id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER,use_base INTEGER)');
$contactPdo->exec('CREATE TABLE customer_default_base(id INTEGER PRIMARY KEY,payment_terms_days INTEGER,invoice_cycle_days INTEGER,revision INTEGER)');
$contactPdo->exec("INSERT INTO customer_default_base VALUES(1,30,30,1);INSERT INTO tenant_customer_defaults VALUES(1,45,60,1,0),(9,90,120,1,0);INSERT INTO customer_tenant_relations VALUES(1,10,21,'7'),(9,10,100,'FREMD')");
$captured=$s;$captured['structure']['blocks']=[['id'=>4500,'offer_id'=>10,'block_id'=>45,'block_code'=>'freight.spot','is_enabled'=>1]];
$capture=static function(array $s)use($contactPdo):array{$contactPdo->beginTransaction();try{return (new App\Tenancy\TenantOfferPdfPaymentTerms())->capture($contactPdo,$s);}finally{$contactPdo->rollBack();}};
foreach(['7'=>'alle 7 Tage',''=>'alle 60 Tage','nach Vereinbarung'=>'nach Vereinbarung','0'=>'alle 0 Tage'] as $raw=>$expected){
 $contactPdo->prepare('UPDATE customer_tenant_relations SET invoice_cycle=? WHERE tenant_id=1')->execute([(string)$raw]);
 $captured['payment_terms']=$capture($captured);
 contactRoleAssert($captured['payment_terms']['values']['daily_price']&&$captured['payment_terms']['values']['invoice_cycle_text']==='','Tenant daily classification changed');
 $before=$contactPdo->queryCount;
 contactRoleAssert(OfferPdfIntroPayment::fromStand($captured)==="Zahlungsziel: netto 21 Tage\nFakturenlauf: ".$expected&&$contactPdo->queryCount===$before,'Tenant customer/default/zero/free introduction cycle missing or read live data');
}
$frozen=OfferPdfIntroPayment::fromStand($captured);
$contactPdo->exec("UPDATE customer_tenant_relations SET invoice_cycle='99'");
contactRoleAssert(OfferPdfIntroPayment::fromStand($captured)===$frozen,'Snapshot reread current invoice cycle');
$historical=$captured;unset($historical['payment_terms']['values']['invoice_cycle_resolved_text']);
$before=$contactPdo->queryCount;contactRoleAssert(OfferPdfIntroPayment::fromStand($historical)==="Zahlungsziel: netto 21 Tage\nFakturenlauf: "&&$contactPdo->queryCount===$before,'Historical capture was reinterpreted');
foreach([null,[],42] as $invalid){$bad=$captured;$bad['payment_terms']['values']['invoice_cycle_resolved_text']=$invalid;try{OfferPdfIntroPayment::fromStand($bad);throw new RuntimeException('Invalid resolved cycle accepted');}catch(DomainException){}}
foreach(['tenant_id','offer_id','customer_id'] as $key){$bad=$captured;$bad['payment_terms'][$key]++;try{OfferPdfIntroPayment::fromStand($bad);throw new RuntimeException('Foreign resolved cycle accepted');}catch(DomainException){}}
$evil=$captured;$evil['payment_terms']['values']['invoice_cycle_resolved_text']='<script>alert(1)</script>&';
$html=(new App\Tenancy\TenantOfferPdfDocument())->compose($evil)['body_html'];
contactRoleAssert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;'),'Resolved invoice cycle not escaped');
foreach(['bad',[],true] as $bad){try{OfferPdfIntroLayout::values(['payment_terms_position'=>$bad]);throw new RuntimeException('Invalid position accepted');}catch(InvalidArgumentException){}}
// Nutzerauftrag 25.11.2026: Zusatztext je Mandant (Migration 547) und je Angebot (Migration 549) im erfassten Stand.
$contactPdo->query('ALTER TABLE tenant_customer_defaults ADD COLUMN intro_payment_note TEXT NULL');
$contactPdo->exec("UPDATE tenant_customer_defaults SET intro_payment_note=CASE tenant_id WHEN 1 THEN 'Rechnungsversand: ausschließlich elektronisch per Mail' ELSE 'FREMD' END");
App\Core\DatabaseSchema::forget($contactPdo);
$contactPdo->exec("UPDATE customer_tenant_relations SET invoice_cycle='7' WHERE tenant_id=1");
$noted=$captured;$noted['payment_terms']=$capture($noted);
contactRoleAssert(OfferPdfIntroPayment::fromStand($noted)==="Zahlungsziel: netto 21 Tage\nFakturenlauf: alle 7 Tage\nRechnungsversand: ausschließlich elektronisch per Mail",'Tenant note missing or foreign');
contactRoleAssert(!str_contains(OfferPdfIntroPayment::fromStand($captured),'Rechnungsversand')&&substr_count(OfferPdfIntroPayment::fromStand($captured),"\n")===1,'Earlier capture gained the note');
$contactPdo->query("ALTER TABLE offers ADD COLUMN payment_note_mode TEXT NOT NULL DEFAULT 'tenant'");$contactPdo->query('ALTER TABLE offers ADD COLUMN payment_note_text TEXT NULL');
App\Core\DatabaseSchema::forget($contactPdo);
$noted['payment_terms']=$capture($noted);
contactRoleAssert(str_ends_with(OfferPdfIntroPayment::fromStand($noted),"\nRechnungsversand: ausschließlich elektronisch per Mail"),'Default offer lost tenant note');
$contactPdo->exec("UPDATE offers SET payment_note_mode='custom',payment_note_text='Rechnung per Post' WHERE id=10");
$noted['payment_terms']=$capture($noted);
contactRoleAssert(OfferPdfIntroPayment::fromStand($noted)==="Zahlungsziel: netto 21 Tage\nFakturenlauf: alle 7 Tage\nRechnung per Post",'Offer note override not captured');
$contactPdo->exec("UPDATE offers SET payment_note_text=NULL WHERE id=10");
$noted['payment_terms']=$capture($noted);
contactRoleAssert(OfferPdfIntroPayment::fromStand($noted)==="Zahlungsziel: netto 21 Tage\nFakturenlauf: alle 7 Tage",'Empty offer override must suppress the line');
$frozenNote=OfferPdfIntroPayment::fromStand($noted);$contactPdo->exec("UPDATE offers SET payment_note_text='Später' WHERE id=10");
contactRoleAssert(OfferPdfIntroPayment::fromStand($noted)===$frozenNote,'Snapshot reread offer note');
$contactPdo->exec("UPDATE offers SET payment_note_mode='tenant',payment_note_text=NULL WHERE id=10");
echo "PASS: tenant/offer payment note capture, empty override, frozen snapshot.\n";
echo "PASS: nine PDF cases including annual daily-only blocks; customer/default/zero/free invoice-cycle capture, immutable historical snapshots, identity boundaries, escaping, no live reads and unchanged daily terms.\n";
