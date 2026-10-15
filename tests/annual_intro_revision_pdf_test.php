<?php
declare(strict_types=1);
require __DIR__.'/offer_intro_layout_pdf_test.php';
use App\Services\OfferPdfIntroLayout;
use App\Services\OfferPdfIntroContacts;
use App\Services\OfferPdfIntroduction;
$intro=OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>'grouped','date_contact_gap_mm'=>6,'title_display'=>'hide','sales_contact_display'=>'hide','text_divider'=>'line']);
$cover=App\Services\OfferPdfCoverLayout::values(['layout'=>'stacked']);
$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=?,pdf_intro_layout_json=? WHERE id=101')->execute([json_encode($cover),json_encode($intro)]);
$contactPdo->exec("UPDATE wenzel_contacts SET name='Max Muster',function_title='Kundenbetreuung',email='max@example.test',phone='+43 3136 000-10',mobile='+43 664 0000000' WHERE id=2");
$contactPdo->exec("UPDATE wenzel_contacts SET name='Anna Beispiel',function_title='Disposition Teil & Komplettladungen',email='anna@example.test',phone='+43 3136 000-20',mobile='+43 664 1111111' WHERE id=1");
$offer['template_id']=101;$offer['offer_number']='MUSTER-2026';$offer['title']='Jahresofferte';$offer['valid_from']='2026-10-12';$offer['valid_until']='2026-10-27';
$rows=pdfGenerationTestRows();
$contactPdo->exec("DELETE FROM offer_contact_assignments WHERE offer_id=10 AND assignment_role='sales'; INSERT INTO offer_contact_assignments(offer_id,contact_id,assignment_role,show_on_pdf) VALUES(10,2,'sales',1)");
$baseStand['content']['offer_contact_assignments'][]=['offer_id'=>10,'contact_id'=>2,'assignment_role'=>'sales','show_on_pdf'=>1];
foreach(['grouped','grouped-missing-contacts','grouped-missing-date','grouped-long','grouped-escaped'] as $case) {
 $o=$offer;$r=$rows;$s=$baseStand;$s['content']['offer']=$o+['tenant_id'=>1];
 $s['catalogs']['template'][101]=['id'=>101,'pdf_layout_key'=>'annual','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($cover),'pdf_intro_layout_json'=>json_encode($intro)];
 $s['parties']['internal_contacts']=[];
 foreach($contactPdo->query('SELECT * FROM wenzel_contacts WHERE id IN(1,2)')->fetchAll(PDO::FETCH_ASSOC) as $contact)$s['parties']['internal_contacts'][(int)$contact['id']]=$contact;
 if($case==='grouped-missing-contacts') {
  $contactPdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=0 WHERE offer_id=10');
  foreach($s['content']['offer_contact_assignments'] as &$assignment)$assignment['show_on_pdf']=0;unset($assignment);
 }
 if($case==='grouped-missing-date')unset($o['valid_from']);
 if($case==='grouped-long') {
  $r['blocks'][0]['content']=pdfGenerationTestText(str_repeat('Vollständiger langer Einleitungstext. ',220).' ENDE EINLEITUNG');
  $s['parties']['internal_contacts'][1]['name']=str_repeat('Langer Doppelname ',12);
  $s['parties']['internal_contacts'][1]['function_title']=str_repeat('Disposition Teil- und Komplettladungen ',8);
  foreach(['name','function_title'] as $key)$contactPdo->prepare('UPDATE wenzel_contacts SET '.$key.'=? WHERE id=1')->execute([$s['parties']['internal_contacts'][1][$key]]);
 }
 if($case==='grouped-escaped') {
  $s['parties']['internal_contacts'][1]['name']='<script>alert("x")</script> & Kontakt';
  $s['parties']['internal_contacts'][1]['function_title']='Funktion <b>Test</b>';
  $s['parties']['internal_contacts'][1]['email']='bad" onclick="x';
  foreach(['name','function_title','email'] as $key)$contactPdo->prepare('UPDATE wenzel_contacts SET '.$key.'=? WHERE id=1')->execute([$s['parties']['internal_contacts'][1][$key]]);
 }
 $s['content']['offer']=$o+['tenant_id'=>1];$b=$r['blocks'];foreach($b as &$v){$v['config_json']=json_encode($v['config_json']);$v['sort_order']=$v['id'];}unset($v);$s['content']['offer_block_instances']=$b;
 unset($s['sha256']);$s['sha256']=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR));
 $html=(new App\Tenancy\TenantOfferPdfDocument())->compose($s)['body_html'];
 $before=$contactPdo->queryCount;
 $pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/annual-intro-test'))->render($s);
 contactRoleAssert($contactPdo->queryCount===$before,'Live tenant reads');file_put_contents($output.'/'.$case.'-tenant.pdf',$pdf);
 file_put_contents($output.'/'.$case.'-legacy.pdf',App\Services\OfferPdfGenerationService::render($contactPdo,$o,$r,$settings,null,null));
 $contacts=App\Services\OfferPdfDataService::coverContacts($o);
 $native=new App\Pdf\SimplePdf();
 OfferPdfIntroduction::native($native,$o,$intro,$cover,15,16,[],'Einleitungstext',false,null,'annual',$contacts[1],$contacts[0]);
 file_put_contents($output.'/'.$case.'-native.pdf',$native->output());
 if($case==='grouped') {
  foreach(['Gültigkeit','von:','bis:','Zuständige Kontaktperson für dieses Angebot:','Disposition Teil &amp; Komplettladungen','mailto:anna@example.test','+43 3136 000-20'] as $needle)contactRoleAssert(str_contains($html,$needle),'Missing '.$needle);
  $introHtml=substr($html,strpos($html,'Gültigkeit'));
  contactRoleAssert(!str_contains($introHtml,'Ihr Kundenbetreuer')&&!str_contains($introHtml,'Max Muster')&&!str_contains($introHtml,'max@example.test')&&!str_contains($introHtml,'+43 664 0000000'),'Sales contact in introduction');
  $segment=explode('<pagebreak', $introHtml)[0];
  contactRoleAssert(substr_count($segment,'class="cover-divider"')===1,'Introduction divider missing/duplicated');
  contactRoleAssert(substr_count($html,'Jahresofferte')===1,'Offer title repeated outside cover');
  $groups=OfferPdfIntroContacts::groups($contacts[1],$contacts[0]);
  contactRoleAssert($groups[0]['lines'][2]['text']==='+43 664 0000000','Sales mobile preference');
  contactRoleAssert($groups[1]['lines'][3]['text']==='+43 3136 000-20','Processor phone preference');
 }
 if($case==='grouped-missing-contacts') {
  contactRoleAssert(!str_contains($html,'Zuständige Kontaktperson')&&!str_contains($html,'Ihr Kundenbetreuer'),'Hidden contact leaked');
  $contactPdo->exec('UPDATE offer_contact_assignments SET show_on_pdf=1 WHERE offer_id=10 AND assignment_role IN ("sales","processor")');
 }
 if($case==='grouped-escaped')contactRoleAssert(!str_contains($html,'<script>') && !str_contains($html,'mailto:bad') && str_contains($html,'&lt;script&gt;'),'Contact escaping');
}
contactRoleAssert(OfferPdfIntroContacts::groups(['name'=>'Nur Name'],null)[0]['lines']===[['text'=>'Nur Name','email'=>false]],'Missing fields invented');
contactRoleAssert(OfferPdfIntroContacts::groups(['phone'=>'+43 1'],null)[0]['lines'][0]['text']==='+43 1','Sales fallback');
contactRoleAssert(OfferPdfIntroContacts::groups(null,['mobile'=>'+43 2'])[0]['lines'][0]['text']==='+43 2','Processor fallback');
contactRoleAssert(OfferPdfIntroContacts::groups(null,['name'=>'Kontakt','function_title'=>'','role_title'=>'Alter Titel'])[0]['lines']===[['text'=>'Kontakt','email'=>false]],'Explicit blank function replaced');
contactRoleAssert(OfferPdfIntroContacts::groups(['mobile'=>'   ','phone'=>'+43 3'],null)[0]['lines'][0]['text']==='+43 3','Blank mobile blocks fallback');
foreach(['bad',[],true] as $bad){try{OfferPdfIntroLayout::values(['contact_layout'=>$bad]);throw new RuntimeException('Invalid mode accepted');}catch(InvalidArgumentException){}}
echo "PASS: grouped annual contacts, role mapping, mobile/phone preference, missing/hidden fields, escaping, long PDF flow and zero live tenant queries.\n";

foreach(['title_display','sales_contact_display','text_divider'] as $key)foreach(['bad',[],true] as $bad){try{OfferPdfIntroLayout::values([$key=>$bad]);throw new RuntimeException('Invalid setting accepted');}catch(InvalidArgumentException){}}
