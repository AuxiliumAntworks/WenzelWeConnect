<?php
declare(strict_types=1);
require __DIR__.'/support/offer_customer_terms_bootstrap.php';

use App\Services\OfferPaymentTermsService as Terms;

$pdo = $contactPdo;
foreach (['block_code','library_code','code'] as $field) {
    contactRoleAssert(Terms::isPaymentTermsBlock([$field=>' LOGISTICS.PAYMENT_TERMS ']), 'Payment block code alias was not normalized.');
}
contactRoleAssert(!Terms::isOfferTermsBlock(['block_code'=>'logistics.payment_terms','structure_area_key'=>'terms']), 'Legacy payment block was classified as offer conditions.');
foreach ([['block_code'=>'terms.conditions'],['structure_area_key'=>'terms'],['name'=>'Offertbedingungen'],['title'=>'Übernahmebedingungen']] as $block) {
    contactRoleAssert(Terms::isOfferTermsBlock($block) && Terms::usesTermsPdfTypography($block), 'Offer conditions lost classification/typography: '.json_encode($block));
}
contactRoleAssert(!Terms::isOfferTermsBlock(['block_code'=>'other','name'=>'Unrelated']), 'Unrelated block acquired terms classification.');
orderingAssertSame('{offer.payment_terms_content}', Terms::contentTemplate(), 'Canonical payment block content changed.');
orderingAssertSame('{offer.customer_payment_terms}', Terms::customerPaymentTermsVariable(), 'Customer terms variable changed.');
$block = ['block_code'=>'terms.conditions'];
foreach (['{offer.customer_payment_terms}','{{offer.customer_payment_terms}}','{offer.payment_terms_content}','{{offer.payment_terms_content}}'] as $variable) {
    $text = 'Existing '.$variable;
    orderingAssertSame($text, Terms::contentWithCustomerPaymentTerms($text,$block), 'Existing variable was appended a second time.');
}
orderingAssertSame("Conditions\n\n{offer.customer_payment_terms}", Terms::contentWithCustomerPaymentTerms('Conditions',$block), 'Plain conditions did not append the payment paragraph.');
orderingAssertSame('{offer.customer_payment_terms}', Terms::contentWithCustomerPaymentTerms('',$block), 'Empty conditions did not receive a variable.');
orderingAssertSame('Unchanged', Terms::contentWithCustomerPaymentTerms('Unchanged',['block_code'=>'other']), 'Unrelated content was modified.');
$document = ['time'=>123,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Quoted "text" & Ümlaut']]],'version'=>'2.0'];
$json = Terms::contentWithCustomerPaymentTerms(json_encode($document,JSON_THROW_ON_ERROR),$block);
$decoded = json_decode($json,true,flags:JSON_THROW_ON_ERROR);
orderingAssertSame($document['blocks'][0], $decoded['blocks'][0], 'Appending terms changed existing Editor.js text.');
orderingAssertSame(['type'=>'paragraph','data'=>['text'=>'{offer.customer_payment_terms}']], $decoded['blocks'][1], 'Payment variable was not a separate Editor.js paragraph.');
contactRoleAssert($decoded['time']===123 && $decoded['version']==='2.0', 'Appending terms changed Editor.js metadata.');
orderingAssertSame($json, Terms::contentWithCustomerPaymentTerms($json,$block), 'Editor.js payment paragraph was appended twice.');

contactTestSettings(['customer_default_payment_terms_days'=>'45','customer_default_invoice_cycle_days'=>'60']);
$snapshot = Terms::snapshot($pdo,10);
orderingAssertSame('2 % Skonto in 7 Tagen, netto 21 Tage', $snapshot['payment_terms_text'], 'Current customer terms did not override defaults.');
orderingAssertSame('alle 14 Tage', $snapshot['invoice_cycle_text'], 'Customer invoice cycle was not formatted.');
orderingAssertSame('customer', $snapshot['payment_terms_source'], 'Payment source metadata changed.');
$map = Terms::placeholderMap($pdo,10);
foreach (['offer.payment_terms_content','offer.customer_payment_terms','customer.payment_terms','customer.invoice_cycle'] as $key) {
    orderingAssertSame($map['{'.$key.'}'], $map['{{'.$key.'}}'], 'Payment variable brace forms differ.');
}
orderingAssertSame($snapshot['content'], $map['{offer.customer_payment_terms}'], 'Composite payment variable lost invoice cycle.');
orderingAssertSame($snapshot['payment_terms_text'], $map['{customer.payment_terms}'], 'Plain payment variable acquired unrelated content.');
$pdo->exec('UPDATE customers SET payment_terms_days=NULL WHERE id=10');
orderingAssertSame('2 % Skonto in 7 Tagen', Terms::snapshot($pdo,10)['payment_terms_text'], 'Customer discount tiers incorrectly acquired default net days.');
$pdo->exec('DELETE FROM customer_payment_discount_tiers WHERE customer_id=10');
$fallback = Terms::snapshot($pdo,10);
orderingAssertSame('netto 45 Tage', $fallback['payment_terms_text'], 'Fully missing customer terms did not use defaults.');
orderingAssertSame('settings', $fallback['payment_terms_source'], 'Default payment source metadata changed.');
$pdo->exec("UPDATE customers SET payment_terms_days=0,invoice_cycle='nach Vereinbarung' WHERE id=10");
$zero = Terms::snapshot($pdo,10);
orderingAssertSame('netto 0 Tage', $zero['payment_terms_text'], 'Explicit zero net days used defaults.');
orderingAssertSame('nach Vereinbarung', $zero['invoice_cycle_text'], 'Free-text invoice cycle was not preserved.');
$pdo->exec("UPDATE customers SET invoice_cycle='' WHERE id=10");
orderingAssertSame('alle 60 Tage', Terms::snapshot($pdo,10)['invoice_cycle_text'], 'Empty invoice cycle did not use defaults.');
logisticsTestBlock(4500,'freight.spot',[],0,12);
$pdo->exec('UPDATE offer_block_instances SET block_id=45 WHERE id=4500');
$daily = Terms::snapshot($pdo,12);
contactRoleAssert($daily['daily_price'] && $daily['invoice_cycle_text']==='' && !str_contains($daily['content'],'Fakturenlauf'), 'Pure daily-price offer retained invoice cycle.');
foreach (['payment_terms_days','invoice_cycle'] as $column) { $pdo->query('ALTER TABLE customers DROP COLUMN '.$column); }
$legacy = Terms::snapshot($pdo,10);
orderingAssertSame('netto 45 Tage', $legacy['payment_terms_text'], 'Legacy customer schema lost net-days fallback.');
orderingAssertSame('alle 60 Tage', $legacy['invoice_cycle_text'], 'Legacy customer schema lost invoice-cycle fallback.');
orderingAssertSame('netto 45 Tage', Terms::snapshot($pdo,999)['payment_terms_text'], 'Missing offer did not use defaults.');
echo "offer payment terms service test passed\n";
