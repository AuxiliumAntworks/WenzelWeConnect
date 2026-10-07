<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_content_bootstrap.php';

use App\Services\OfferTextVariableService as Variables;

$pdo=$contactPdo;
orderingAssertSame('Alpha',Variables::contactLastName(['contact_last_name'=>' Alpha ','last_name'=>'Ignored']),'Contact surname precedence changed.');
orderingAssertSame('Dr.',Variables::contactTitle(['title'=>' Dr. ']),'Legacy contact title fallback changed.');
foreach (['frau','female','mrs','ms'] as $salutation) {
    orderingAssertSame('Sehr geehrte Frau Dr. Alpha,',Variables::salutation(['contact_salutation'=>$salutation,'contact_title'=>'Dr.','contact_last_name'=>'Alpha']),'Female salutation alias changed.');
}
foreach (['herr','male','mr'] as $salutation) {
    orderingAssertSame('Sehr geehrter Herr Beta',Variables::salutationFormal(['salutation'=>$salutation,'last_name'=>'Beta']),'Male salutation alias changed.');
}
orderingAssertSame('Sehr geehrte Damen und Herren,',Variables::letterSalutation([]),'Missing contact fallback changed.');
orderingAssertSame('',Variables::salutationShort(['salutation'=>'divers','last_name'=>'Gamma']),'Neutral short salutation changed.');
orderingAssertSame('guten Tag Alex Gamma',Variables::personalSalutationClause(['first_name'=>'Alex','last_name'=>'Gamma'],false),'Neutral multi-contact salutation changed.');
orderingAssertSame([301,302,304],array_column(Variables::salutationContacts(textTestOffer()),'id'),'Customer contacts lost order or included a different customer.');
orderingAssertSame('Sehr geehrte Frau Dr. Alpha, sehr geehrter Herr Beta, guten Tag Alex Gamma,',Variables::letterSalutation(textTestOffer()),'Multi-contact salutation lost ordering, case or punctuation.');
orderingAssertSame('Sehr geehrte Frau Dr. Alpha,',Variables::letterSalutation(textTestOffer(11)),'Single-contact offer salutation changed.');

$aliases=Variables::withBraceAliases(['{one}'=>'A','{{two}}'=>'B','{fixed}'=>'C','{{fixed}}'=>'D','plain'=>'E']);
orderingAssertSame('A',$aliases['{{one}}'],'Double-brace alias missing.');
orderingAssertSame('B',$aliases['{two}'],'Single-brace alias missing.');
orderingAssertSame('D',$aliases['{{fixed}}'],'Explicit alias value was overwritten.');
contactRoleAssert(!isset($aliases['{plain}']),'Non-placeholder key was expanded.');
textTestGlobal('custom','Global <value>');
textTestGlobal('inactive','Hidden',0);
textTestGlobal('customer.name','Wrong customer');
textTestGlobal('customer_name','Legacy alias');
$editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Line one']],['type'=>'paragraph','data'=>['text'=>'Line two']]]],JSON_THROW_ON_ERROR);
textTestGlobal('rich',$editor);
contactRoleAssert(Variables::globalVariablesReady(),'Global variable table not recognized.');
$global=Variables::globalVariableMap();
contactRoleAssert(!isset($global['{inactive}']) && $global['{custom}']===$global['{{custom}}'],'Inactive global value or brace equivalence changed.');
orderingAssertSame("Line one\n\nLine two",$global['{rich}'],'Editor.js global value did not become plain text.');
orderingAssertSame('<b>Raw HTML</b>',Variables::globalPlainValue(' <b>Raw HTML</b> '),'Legacy raw global value changed.');
$offer=textTestOffer();
$_SESSION['user_id']=102;
$map=Variables::placeholderMap($offer,10,104);
orderingAssertSame('Muster & Partner',$map['{customer.name}'],'Global variable overrode a canonical system value.');
orderingAssertSame('Muster & Partner',$map['{{customer.name}}'],'Global variable overrode the system double-brace value.');
// Historical explicitly stored aliases retain their existing precedence.
orderingAssertSame('Legacy alias',$map['{customer_name}'],'Legacy explicit alias precedence changed.');
orderingAssertSame('Muster & Partner',$map['{{customer_name}}'],'Legacy alias overwrote the original system key.');
orderingAssertSame('Author signature',$map['{wenzel.signatur.aussendienst}'],'Signature fallback was not reused.');
$audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
contactRoleAssert($audit['user_id']===104 && $audit['entity_id']==='10','Variable resolution lost explicit audit identity.');

textTestGlobal('quote',"A \"quote\" \\ path\nÜmlaut {custom}");
$document=['time'=>123,'blocks'=>[['type'=>'table','data'=>['content'=>[['{quote}','{{offer.number}}'],['{unknown}','{customer.name}']],'flag'=>true]],['type'=>'list','data'=>['items'=>[['content'=>'{custom}','items'=>['{quote}']]]]]],'version'=>'2.0'];
$json=Variables::replace(json_encode($document,JSON_THROW_ON_ERROR),$offer,10,104);
$decoded=json_decode($json,true,flags:JSON_THROW_ON_ERROR);
orderingAssertSame("A \"quote\" \\ path\nÜmlaut {custom}",$decoded['blocks'][0]['data']['content'][0][0],'Nested replacement corrupted quotes, Unicode or replaced inserted placeholders again.');
orderingAssertSame('W-2026-123',$decoded['blocks'][0]['data']['content'][0][1],'Nested table placeholder missing.');
orderingAssertSame('{unknown}',$decoded['blocks'][0]['data']['content'][1][0],'Unknown placeholder disappeared.');
contactRoleAssert($decoded['time']===123 && $decoded['blocks'][0]['data']['flag']===true && $decoded['version']==='2.0','Replacement changed non-string Editor.js metadata.');
orderingAssertSame('Global <value>|Global <value>|{unknown}',Variables::replace('{custom}|{{custom}}|{unknown}',$offer,10,104),'Plain placeholder replacement changed.');
orderingAssertSame('{"blocks": broken}',Variables::replace('{"blocks": broken}',$offer,10,104),'Invalid JSON was rewritten.');

foreach (['offer.customer_payment_terms','customer.payment_terms','customer.invoice_cycle'] as $key) { textTestGlobal($key,'Wrong terms'); }
$terms=Variables::replace('{offer.customer_payment_terms}|{{customer.payment_terms}}|{customer.invoice_cycle}',$offer,10,104);
contactRoleAssert(str_contains($terms,'2 % Skonto in 7 Tagen, netto 21 Tage') && str_contains($terms,'alle 14 Tage') && !str_contains($terms,'Wrong terms'),'Live customer payment terms lost precedence over globals.');
logisticsTestBlock(4500,'freight.spot',[],0,12);
$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
$daily=Variables::replace('{offer.customer_payment_terms}|{customer.invoice_cycle}',textTestOffer(12),12,104);
contactRoleAssert(str_contains($daily,'netto 21 Tage') && !str_contains($daily,'Fakturenlauf') && str_ends_with($daily,'|'),'Daily-price terms unexpectedly included the invoice cycle.');
$catalog=Variables::systemVariableCatalog();
contactRoleAssert(in_array('mandant.signatur.aussendienst',array_column($catalog,'key'),true) && in_array('pdf_pagebreak',array_column($catalog,'key'),true),'System variable catalog lost signature or page-break entries.');
$pdo->exec('DROP TABLE global_text_variables');
contactRoleAssert(!Variables::globalVariablesReady() && Variables::globalVariableMap()===[],'Older schema without global variables no longer degrades gracefully.');
echo "offer text variable service test passed\n";

$pdo->exec("UPDATE wenzel_contacts SET phone='',mobile='+43 664 987'");
orderingAssertSame('Telefon: +43 664 987',Variables::replace('Telefon: {user.phone.cl}',$offer,10,104),'Clear-line must retain mobile fallback in legacy offer text');
$pdo->exec("UPDATE wenzel_contacts SET phone='',mobile=''");
orderingAssertSame("Vorher\nNachher",Variables::replace("Vorher\nTelefon: {user.phone.cl}\nNachher",$offer,10,104),'Clear-line must remove empty legacy offer text line');
