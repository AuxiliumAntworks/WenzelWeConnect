<?php
declare(strict_types=1);
require_once __DIR__.'/offer_contact_roles_bootstrap.php';

$contactPdo->query('ALTER TABLE offers ADD COLUMN customer_contact_id INTEGER');
$contactPdo->query('ALTER TABLE customers ADD COLUMN payment_terms_days INTEGER');
$contactPdo->query('ALTER TABLE customers ADD COLUMN invoice_cycle TEXT');
$contactPdo->exec('CREATE TABLE customer_contacts (id INTEGER PRIMARY KEY, customer_id INTEGER, salutation TEXT, title TEXT, first_name TEXT, last_name TEXT, email TEXT)');
App\Services\CustomerPaymentTermsService::ensureSchema($contactPdo);
$contactPdo->exec("INSERT INTO customer_contacts VALUES (301,10,'frau','Dr.','Ada','Alpha','ada@example.test'),(302,10,'herr','','Ben','Beta','ben@example.test'),(303,11,'frau','','Foreign','Contact','foreign@example.test'),(304,10,'divers','','Alex','Gamma','alex@example.test')");
$contactPdo->exec('UPDATE offers SET customer_contact_id=301 WHERE id IN (10,11,12)');
$contactPdo->exec("UPDATE customers SET payment_terms_days=21,invoice_cycle='14' WHERE id=10");
$contactPdo->exec('INSERT INTO customer_payment_discount_tiers (id,customer_id,days,discount_percent,sort_order,created_at,updated_at) VALUES (1,10,7,2,10,NOW(),NOW())');

App\Services\OfferCustomerContactService::ensureSchema($contactPdo);
$contactPdo->exec('INSERT INTO offer_customer_contacts (offer_id,customer_contact_id,is_primary,receive_email,sort_order) VALUES (10,302,0,1,20),(10,303,0,1,30),(10,304,0,1,40)');

// Only the shared settings upsert remains global. All contact/payment queries,
// validation and writes execute the real extracted services.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    if (!preg_match('/^function upsert_offer_setting_compat\([^\n]*\n.*?^}\n/ms', $source, $match)) {
        throw new RuntimeException('Shared setting upsert missing.');
    }
    eval($match[0]);
})();
function offer_setting(string $key,string $default = ''): string { return offer_setting_value($key,$default); }

function customerTermsAssertThrows(callable $action, string $message): void {
    try { $action(); } catch (RuntimeException) { return; }
    throw new RuntimeException($message);
}
function customerTermsContactRows(PDO $pdo): array {
    return $pdo->query('SELECT offer_id,customer_contact_id,is_primary,receive_email,sort_order FROM offer_customer_contacts ORDER BY offer_id,sort_order,customer_contact_id')->fetchAll();
}
