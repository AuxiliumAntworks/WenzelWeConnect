<?php
declare(strict_types=1);
require __DIR__.'/support/offer_customer_terms_bootstrap.php';

use App\Services\CustomerPaymentTermsService as Terms;

$pdo = $contactPdo;
$tiers = Terms::tiersFromInput(['14','7','','0'],['1,50','3,257','','5'],30);
orderingAssertSame([['days'=>0,'discount_percent'=>5.0],['days'=>7,'discount_percent'=>3.26],['days'=>14,'discount_percent'=>1.5]], $tiers, 'Skonto sorting, decimal comma, zero days or rounding changed.');
orderingAssertSame([], Terms::tiersFromInput([''],[''],null), 'Blank tier was not ignored.');
// Skontofrist am oder nach dem Netto-Zahlungsziel ist zulässig (Nutzerentscheidung 20.11.2026).
orderingAssertSame([['days'=>14,'discount_percent'=>3.0]], Terms::tiersFromInput(['14'],['3'],14), 'Discount period equal to net days rejected.');
orderingAssertSame([['days'=>20,'discount_percent'=>3.0]], Terms::tiersFromInput(['20'],['3'],10), 'Discount period after net days rejected.');
orderingAssertSame([['days'=>0,'discount_percent'=>1.0]], Terms::tiersFromInput(['0'],['1'],0), 'Zero discount period with zero net days rejected.');
orderingAssertSame([['days'=>3650,'discount_percent'=>100.0]], Terms::tiersFromInput(['3650'],['100'],null), 'Inclusive upper limits changed.');
foreach ([
    [array_fill(0,11,'1'),array_fill(0,11,'1'),null],
    [['7'],[],30], [[],['2'],30], [['1.5'],['2'],30], [['-1'],['2'],30],
    [['3651'],['2'],null], [['7'],['invalid'],30], [['7'],['0'],30],
    [['7'],['100.01'],30], [['7'],['0.001'],30],
    [['7','7'],['3','2'],30], [['7','14'],['2','2'],30],
    [['7','14'],['2','3'],30],
] as [$days,$percent,$net]) {
    customerTermsAssertThrows(fn()=>Terms::tiersFromInput($days,$percent,$net), 'Invalid discount tiers accepted: '.json_encode([$days,$percent,$net]));
}
orderingAssertSame('3,26 % Skonto in 7 Tagen, 1,5 % Skonto in 14 Tagen, netto 30 Tage', Terms::display(30,array_slice($tiers,1)), 'Payment terms formatting changed.');
orderingAssertSame('—', Terms::display(null,[]), 'Missing payment conditions lost their display fallback.');
orderingAssertSame('netto 0 Tage', Terms::display(0,[]), 'Zero net days were treated as missing.');

$other = Terms::discountTiers($pdo,10);
Terms::ensureSchema($pdo);
Terms::saveDiscountTiers($pdo,11,$tiers);
orderingAssertSame($tiers, Terms::discountTiers($pdo,11), 'Tier persistence changed order, rounding or values.');
orderingAssertSame($other, Terms::discountTiers($pdo,10), 'Tier save changed another customer.');
orderingAssertSame([10,20,30], $pdo->query('SELECT sort_order FROM customer_payment_discount_tiers WHERE customer_id=11 ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN), 'Stored tier positions changed.');
$pdo->beginTransaction();
Terms::saveDiscountTiers($pdo,11,[]);
contactRoleAssert($pdo->inTransaction(), 'Tier save committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($tiers, Terms::discountTiers($pdo,11), 'Caller rollback did not restore discount tiers.');
$pdo->exec("CREATE TRIGGER tier_insert_failure BEFORE INSERT ON customer_payment_discount_tiers WHEN NEW.days=14 BEGIN SELECT RAISE(ABORT,'forced tier write failure'); END");
$pdo->beginTransaction();
customerTermsAssertThrows(fn()=>Terms::saveDiscountTiers($pdo,11,$tiers), 'Tier write failure was swallowed.');
contactRoleAssert($pdo->inTransaction(), 'Failed tier save closed the caller transaction.');
$pdo->rollBack();
$pdo->exec('DROP TRIGGER tier_insert_failure');
orderingAssertSame($tiers, Terms::discountTiers($pdo,11), 'Failed tier save could not be rolled back.');
Terms::saveDiscountTiers($pdo,11,[]);
orderingAssertSame([], Terms::discountTiers($pdo,11), 'Clearing tiers retained old values.');

Terms::ensureDefaults($pdo);
contactTestRefreshSettings();
orderingAssertSame(30, Terms::defaultDays('customer_default_payment_terms_days'), 'Default net days were not initialized.');
$pdo->exec("UPDATE offer_settings SET setting_value='45' WHERE setting_key='customer_default_payment_terms_days'");
Terms::ensureDefaults($pdo);
contactTestRefreshSettings();
orderingAssertSame(45, Terms::defaultDays('customer_default_payment_terms_days'), 'Reinitialization overwrote a configured default.');
foreach (['0'=>0,'9999'=>3650,'-1'=>17,'1.5'=>17,''=>17,' 20 '=>17] as $raw=>$expected) {
    contactTestSettings(['days'=>(string)$raw]);
    orderingAssertSame($expected, Terms::defaultDays('days',17), 'Default day validation changed.');
}
$pdo->exec('DROP TABLE customer_payment_discount_tiers');
orderingAssertSame([], Terms::discountTiers($pdo,10), 'Missing legacy tier table no longer degrades gracefully.');
echo "customer payment terms service test passed\n";
