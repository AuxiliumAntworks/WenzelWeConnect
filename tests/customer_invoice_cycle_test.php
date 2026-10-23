<?php
declare(strict_types=1);
// Uses the actual form and isolated in-memory database, including signed tenant concurrency checks.
require __DIR__.'/tenant_customer_payment_form_test.php';
use App\Services\CustomerPaymentTermsService as Terms;
use App\Services\OfferPaymentTermsService as OfferTerms;
use App\Tenancy\TenantCustomerPaymentTerms;
foreach ([['order','stale period','pro Auftrag'],['period','jeweils am Monatsende','jeweils am Monatsende'],['period','7','7'],['period','','']] as [$mode,$raw,$expected]) {
    $state=[];
    $result=$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>$mode,'invoice_cycle'=>$raw]),[],$state,'POST',7,true,false,[],null,$fresh(1));
    mailCheck(str_contains($result['redirect'],'saved=1'),'Mode saved: '.$mode);
    mailSame($expected,$store->read(2,1)['invoice_cycle'],'Actual tenant storage');
    $loaded=$form->process($pdo,1,[],[],[],$state,'GET',7,true,false,[],null,$fresh(1));
    mailSame($expected,$loaded['data']['customer']['invoice_cycle'],'Full form reload');
    mailSame('global legacy',$pdo->query('SELECT invoice_cycle FROM customers WHERE id=1')->fetchColumn(),'Legacy value untouched');
    mailSame(false,$store->read(1,1)['exists'],'Other tenant untouched');
    $snapshot=OfferTerms::formatSnapshot(60,$expected,[],30,30,false);
    mailSame($expected==='7'?'alle 7 Tage':($expected===''?'alle 30 Tage':$expected),$snapshot['invoice_cycle_text'],'Existing output interprets new/old values');
}
mailSame('nach Vereinbarung',Terms::invoiceCycleFromInput(['invoice_cycle'=>'nach Vereinbarung']),'Previously open form stays compatible');
mailSame('pro Auftrag',Terms::invoiceCycleFromInput(['invoice_cycle_mode'=>'order']),'Disabled period input is optional');
mailSame(str_repeat('ä',120),Terms::invoiceCycleFromInput(['invoice_cycle_mode'=>'period','invoice_cycle'=>str_repeat('ä',120)]),'120 Unicode characters accepted');
foreach ([['invoice_cycle_mode'=>'invalid'],['invoice_cycle_mode'=>[]],['invoice_cycle_mode'=>'period','invoice_cycle'=>[]],['invoice_cycle_mode'=>'period','invoice_cycle'=>str_repeat('ä',121)]] as $invalid) {
    $before=TenantCustomerPaymentTerms::version($store->read(2,1));$state=[];
    $result=$form->process($pdo,1,[],array_replace($post,$invalid),[],$state,'POST',7,true,false,[],null,$fresh(1));
    mailCheck(str_contains($result['redirect'],'error=payment-terms'),'Invalid mode/value rejected');
    mailSame($before,TenantCustomerPaymentTerms::version($store->read(2,1)),'Invalid input has no payment write');
}
$state=[];$result=$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>'order','payment_discount_days'=>['80']]),[],$state,'POST',7,true,false,[],null,$fresh(1));
mailSame('pro Auftrag',$state['customer_form_recovery']['customer']['invoice_cycle'],'Order selection survives unrelated validation');
$stale=$fresh(1);$pdo->exec('UPDATE customer_tenant_relations SET revision=revision+1 WHERE tenant_id=2 AND customer_id=1');$state=[];
$result=$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>'order']),[],$state,'POST',7,true,false,[],null,$stale);
mailCheck(str_contains($result['redirect'],'payment-conflict'),'Order selection does not bypass concurrent update check');
mailSame('pro Auftrag',$state['customer_form_recovery']['customer']['invoice_cycle'],'Order selection survives conflict');
foreach (['locked','active'] as $status) {
    $pdo->prepare('UPDATE users SET status=? WHERE id=7')->execute([$status]);
    if ($status==='active') $pdo->exec('DELETE FROM user_roles WHERE user_id=7');
    try { $state=[];$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>'order']),[],$state,'POST',7,true,false,[],null,$fresh(1));throw new LogicException('Revoked access accepted'); }
    catch (RuntimeException $error) { mailSame(403,$error->getCode(),'Locked/revoked sysadmin denied'); }
}
$pdo->exec("INSERT INTO roles VALUES(2,'editor','Editor')");
$pdo->exec("INSERT INTO permissions VALUES(1,'customers.edit')");
$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
$pdo->exec('INSERT INTO user_roles VALUES(7,2)');
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(7,2,'active')");
$pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=2');
$state=[];$result=$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>'order']),[],$state,'POST',7,true,false,[],null,$fresh(1));
mailCheck(str_contains($result['redirect'],'saved=1'),'Normal authorized editor can save');
$other=['actor'=>7,'tenant'=>1,'expected'=>TenantCustomerPaymentTerms::version($store->read(1,1))];
try { $state=[];$form->process($pdo,1,[],array_replace($post,['invoice_cycle_mode'=>'order']),[],$state,'POST',7,true,false,[],null,$other);throw new LogicException('Cross-tenant editor accepted'); }
catch (RuntimeException $error) { mailSame(403,$error->getCode(),'Normal editor denied other tenant'); }
echo "PASS invoice cycle: order/period save and reload, free text, legacy days/defaults, isolation, validation/recovery, concurrency, locked account and role revocation.\n";
