<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_group_parity_test.php';
use App\Services\OfferContactPdfService as MailPdf;
$contactPdo->exec("UPDATE wenzel_contacts SET email='contact6@example.test' WHERE id=6");
$contactPdo->exec('INSERT OR IGNORE INTO tenant_internal_contacts(tenant_id,contact_id) VALUES(7,6)');
MailPdf::save($contactPdo,10,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact6@example.test']]);
$hidden=$capture($test);
contactRoleAssert(count($hidden['default']['booking'])===1 && isset($hidden['default']['booking'][0]['fallback_text']),'Captured all-hidden mail fallback missing');
$frozen=$test;$frozen['contact_presentation']=$hidden;
$before=$contactPdo->queryCount;
$html=(new App\Tenancy\TenantOfferPdfDocument())->compose($frozen)['body_html'];
contactRoleAssert($before===$contactPdo->queryCount,'Hidden-mail renderer queried live data');
contactRoleAssert(!str_contains($html,'contact6@example.test'),'Captured hidden mailbox leaked');
contactRoleAssert(str_contains($html,App\Services\OfferBookingFallbackService::DEFAULT_TEXT),'Captured replacement text missing');
MailPdf::save($contactPdo,10,['offer_order_mail_pdf_present'=>1,'offer_order_mail_pdf_seen'=>['contact6@example.test'],'offer_order_mail_pdf'=>['contact6@example.test']]);
contactRoleAssert((new App\Tenancy\TenantOfferPdfDocument())->compose($frozen)['body_html']===$html,'Historical capture changed after visibility update');
$visible=$capture($test);
contactRoleAssert(in_array('contact6@example.test',array_column($visible['default']['booking'],'email'),true),'New snapshot did not restore address');
$foreign=$test;$foreign['tenant_id']=9;$foreign['design']['tenant_id']=9;
try{$capture($foreign);throw new RuntimeException('Foreign offer accepted');}catch(DomainException){}
echo "PASS tenant order mail PDF: authorized capture, saved exclusions, replacement text, immutable old capture, no live render queries, foreign offer rejection.\n";
