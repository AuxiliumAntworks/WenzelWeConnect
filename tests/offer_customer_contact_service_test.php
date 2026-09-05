<?php
declare(strict_types=1);
require __DIR__.'/support/offer_customer_terms_bootstrap.php';

use App\Services\OfferCustomerContactService as Contacts;

$pdo = $contactPdo;
orderingAssertSame([301,302,304], array_column(Contacts::forOffer($pdo,10),'id'), 'Read lost primary order or included another customer.');
$initial = customerTermsContactRows($pdo);
Contacts::ensureSchema($pdo);
Contacts::ensureSchema($pdo);
orderingAssertSame($initial, customerTermsContactRows($pdo), 'Legacy primary-contact backfill is not idempotent.');
orderingAssertSame([], Contacts::forOffer($pdo,0), 'Invalid offer returned contacts.');
$other = Contacts::forOffer($pdo,11);

Contacts::save($pdo,10,10,301,[304,302,301,303,302,0,-1],[302,303]);
$rows = Contacts::forOffer($pdo,10);
orderingAssertSame([301,304,302], array_column($rows,'id'), 'Save lost stable order, deduplication or customer filtering.');
orderingAssertSame([1,0,0], array_column($rows,'is_primary'), 'Save did not keep exactly one primary contact.');
orderingAssertSame([1,0,1], array_column($rows,'receive_email'), 'Primary/CC selection changed.');
orderingAssertSame([10,20,30], array_column($rows,'sort_order'), 'Contact positions changed.');
orderingAssertSame('ben@example.test', Contacts::ccEmails($pdo,10), 'CC list includes primary, unselected or foreign contacts.');
orderingAssertSame($other, Contacts::forOffer($pdo,11), 'Save changed another offer.');
contactRoleAssert(!$pdo->inTransaction(), 'Service did not commit its own transaction.');

$pdo->exec("INSERT INTO customer_contacts VALUES (305,10,'','','Duplicate','Email',' ben@example.test '),(306,10,'','','Invalid','Email','broken'),(307,10,'','','Empty','Email','')");
Contacts::save($pdo,10,10,301,[301,302,305,306,307],[302,305,306,307]);
orderingAssertSame('ben@example.test', Contacts::ccEmails($pdo,10), 'CC emails were not validated, trimmed and deduplicated.');
Contacts::save($pdo,10,10,303,[304,301,303]);
orderingAssertSame(304, $pdo->query('SELECT customer_contact_id FROM offers WHERE id=10')->fetchColumn(), 'Foreign primary did not fall back to first valid contact.');
Contacts::save($pdo,10,10,0,[]);
orderingAssertSame([], Contacts::forOffer($pdo,10), 'Cleared contacts reappeared through the legacy backfill.');
orderingAssertSame(null, $pdo->query('SELECT customer_contact_id FROM offers WHERE id=10')->fetchColumn(), 'Cleared primary was not synchronized.');
Contacts::save($pdo,10,10,301,[301,304],[304]);

$before = customerTermsContactRows($pdo);
$pdo->beginTransaction();
Contacts::save($pdo,10,10,302,[302]);
contactRoleAssert($pdo->inTransaction(), 'Service committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($before, customerTermsContactRows($pdo), 'Caller rollback did not restore contact assignments.');
orderingAssertSame(301, $pdo->query('SELECT customer_contact_id FROM offers WHERE id=10')->fetchColumn(), 'Caller rollback lost the original primary.');

// Fail after deletion and the first insert, exercising actual transaction rollback.
$pdo->exec("CREATE TRIGGER contact_insert_failure BEFORE INSERT ON offer_customer_contacts WHEN NEW.customer_contact_id=302 BEGIN SELECT RAISE(ABORT,'forced contact write failure'); END");
customerTermsAssertThrows(fn()=>Contacts::save($pdo,10,10,301,[301,302]), 'Contact write failure was swallowed.');
contactRoleAssert(!$pdo->inTransaction(), 'Owned transaction remained open after failure.');
orderingAssertSame($before, customerTermsContactRows($pdo), 'Failed save lost previous contact assignments.');
$pdo->beginTransaction();
customerTermsAssertThrows(fn()=>Contacts::save($pdo,10,10,301,[301,302]), 'Nested contact write failure was swallowed.');
contactRoleAssert($pdo->inTransaction(), 'Failed nested save closed the caller transaction.');
$pdo->rollBack();
$pdo->exec('DROP TRIGGER contact_insert_failure');
orderingAssertSame($before, customerTermsContactRows($pdo), 'Nested rollback did not restore contacts.');

// An offer/customer mismatch must be rejected before deleting existing relations.
Contacts::save($pdo,10,11,303,[303],[303]);
orderingAssertSame($before, customerTermsContactRows($pdo), 'Mismatched customer changed offer contacts.');
Contacts::save($pdo,999,10,301,[301]);
Contacts::save($pdo,0,10,301,[301]);
Contacts::save($pdo,10,0,301,[301]);
orderingAssertSame($before, customerTermsContactRows($pdo), 'Invalid offer/customer reference wrote orphaned contacts.');
echo "offer customer contact service test passed\n";
