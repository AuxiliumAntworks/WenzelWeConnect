<?php
declare(strict_types=1);
// Runs the real customer save service against a synthetic, isolated SQL fixture.
require __DIR__.'/tenant_customer_payment_form_test.php';
use App\Services\CustomerOfferDeliveryPreference as Preference;
use App\Services\OfferShowDataService;

$pdo->exec('ALTER TABLE customers ADD COLUMN preferred_offer_delivery TEXT');
$_SESSION=['user_id'=>7];
$state=[];
$savePreference=function(mixed $value) use($form,$pdo,$post,&$state,$fresh): array {
    return $form->process($pdo,1,[],array_replace($post,[Preference::FIELD=>$value]),[],$state,'POST',7,true,false,[],null,$fresh(1));
};
foreach(['link','pdf',''] as $value) {
    mailCheck(str_contains($savePreference($value)['redirect'],'saved=1'),'Save preference '.$value);
    mailSame($value===''?null:$value,$pdo->query('SELECT preferred_offer_delivery FROM customers WHERE id=1')->fetchColumn(),'Reload saved preference');
}
$savePreference('pdf');
// Predeployment forms omit the field and must leave the selected preference intact.
$form->process($pdo,1,[],$post,[],$state,'POST',7,true,false,[],null,$fresh(1));
mailSame('pdf',$pdo->query('SELECT preferred_offer_delivery FROM customers WHERE id=1')->fetchColumn(),'Old open form preserves preference');
foreach(['bad',['pdf'],null,1] as $bad) {
    mailCheck(str_contains($savePreference($bad)['redirect'],'error=delivery-preference'),'Invalid preference rejected');
    mailSame('pdf',$pdo->query('SELECT preferred_offer_delivery FROM customers WHERE id=1')->fetchColumn(),'Invalid preference does not write');
}
mailThrows(fn()=>Preference::posted([Preference::FIELD=>'pdf'],[]),'Datenbankmigration 402');
mailSame([],Preference::posted([],[]),'No migration required for old forms');
// Live global authority, role withdrawal and ordinary customer editor permissions.
$pdo->exec('DELETE FROM user_roles WHERE user_id=7');
mailThrows(fn()=>$savePreference('link'),'Keine Berechtigung');
$pdo->exec("INSERT INTO roles VALUES(2,'editor','Editor')");
$pdo->exec("INSERT INTO permissions VALUES(1,'customers.edit')");
$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
$pdo->exec('INSERT INTO user_roles VALUES(7,2)');
$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=2");
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(7,2,'active')");
mailCheck(str_contains($savePreference('link')['redirect'],'saved=1'),'Ordinary editor retains existing access');
$pdo->exec("UPDATE users SET status='locked' WHERE id=7");
mailThrows(fn()=>$savePreference('pdf'),'Keine Berechtigung');
$pdo->exec("UPDATE users SET status='active' WHERE id=7");
$pdo->exec('DELETE FROM user_roles WHERE user_id=7');
$pdo->exec('INSERT INTO user_roles VALUES(7,1)');
$savePreference('pdf');
$state=[];
$get=$form->process($pdo,1,[],[],[],$state,'GET',7,true,false,[],null,$fresh(1));
mailSame('pdf',$get['data']['customer'][Preference::FIELD],'Actual GET restores stored choice');
mailSame(true,$get['data']['offerDeliveryPreferenceInstalled'],'Field enabled only with schema');
$state=[];
$created=$form->process($pdo,0,[],array_replace($post,['name'=>'Synthetic delivery creation','main_customer_number'=>'K94002',Preference::FIELD=>'link']),[],$state,'POST',7,true,false,[],null,$fresh(0));
mailCheck(str_contains($created['redirect'],'saved=1'),'New company saves preference');
mailSame('link',$pdo->query("SELECT preferred_offer_delivery FROM customers WHERE main_customer_number='K94002'")->fetchColumn(),'New company preference persisted');

// Actual offer read joins the current company preference, including the tenant path's shared reader.
$pdo->exec('ALTER TABLE offers ADD COLUMN hidden_at TEXT');
$offer=(new OfferShowDataService())->offer($pdo,21);
mailSame('pdf',$offer['customer_preferred_offer_delivery'],'Offer reads company preference');
$pdo->exec("INSERT INTO customers(id,name,preferred_offer_delivery) VALUES(99,'Other synthetic company','link')");
$pdo->exec('UPDATE offers SET customer_id=99 WHERE id=22');
mailSame('link',(new OfferShowDataService())->offer($pdo,22)['customer_preferred_offer_delivery'],'No cross-company preference');

$render=function(string $preference,bool $allowed=true,bool $portal=true): string {
    $o=['id'=>21,'customer_preferred_offer_delivery'=>$preference];
    $offerCustomerSendAllowed=$allowed;$offerPortalReady=$portal;$offerPortalUrl='https://example.test/portal';
    ob_start();require dirname(__DIR__).'/app/Views/offers/customer-delivery-actions.php';return (string)ob_get_clean();
};
foreach(['','link','pdf'] as $preference) {
    $html=$render($preference);$dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
    $link=$xpath->query('//a[contains(@href,"send-link-mail")]')->item(0);
    $pdf=$xpath->query('//a[contains(@href,"send-mail")]')->item(0);
    mailCheck($link!==null&&$pdf!==null,'Both explicit delivery choices retained');
    mailSame($preference!=='pdf',str_contains($link->getAttribute('class'),'is-primary'),'Link color');
    mailSame($preference==='pdf',str_contains($pdf->getAttribute('class'),'is-primary'),'PDF color');
    mailSame($preference===''?0:1,substr_count($html,'is-alternative'),'Exactly one orange alternative for a preference');
    mailSame($preference!=='',str_contains($html,'Im Unternehmensstamm'),'Hint only for stored preference');
    mailSame(0,substr_count($render($preference,false),'href="/system/offers/send'),'Approval lock unchanged');
}
echo "PASS preference: real form saves/reloads/clears, old forms, invalid input, live permissions, offer join, colors, hint and locked actions.\n";
