<?php
declare(strict_types=1);
// Paket B-II-a bug 3: offer/lead notices of a further tenant go to that tenant's customer manager, the legacy owner keeps its column.
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\CustomerActivityNotificationService as Notice;

$pdo = communicationFixture();
$pdo->exec('ALTER TABLE customers ADD COLUMN default_sales_contact_id INTEGER');
$pdo->exec('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT)');
$pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel'),(2,'globalmind')");
$pdo->exec('CREATE TABLE tenant_operation_primary (id INTEGER PRIMARY KEY, tenant_id INTEGER)');
$pdo->exec('INSERT INTO tenant_operation_primary VALUES (1,1)');
$pdo->exec('CREATE TABLE customer_tenant_relations (tenant_id INTEGER, customer_id INTEGER, default_sales_contact_id INTEGER, PRIMARY KEY(tenant_id,customer_id))');
$pdo->exec('CREATE TABLE user_preferences (user_id INTEGER,preference_key TEXT,preference_value TEXT,created_at TEXT,updated_at TEXT,PRIMARY KEY(user_id,preference_key))');
$pdo->exec("INSERT INTO user_preferences VALUES (7,'notifications.customer_offer_created','1',NULL,NULL),(8,'notifications.customer_offer_created','1',NULL,NULL)");
// Legacy column: Jörg (contact 11); Global Mind relation: Özlem (contact 12).
$pdo->exec('UPDATE customers SET default_sales_contact_id=11 WHERE id=1');
$pdo->exec('INSERT INTO customer_tenant_relations VALUES (2,1,12)');

$recipients = static function(int $tenant) use ($pdo): array {
    $pdo->exec('UPDATE offers SET tenant_id='.$tenant.' WHERE id=21');
    return Notice::notify($pdo, 'customer_offer_created', 21, 1, '', new RecordingOfferTransport());
};
mailSame(['joerg@example.test'], $recipients(1), 'Legacy owner offer keeps the customers column');
mailSame(['ozlem@example.test'], $recipients(2), 'Further tenant offer notifies its own customer manager');
$pdo->exec('DELETE FROM customer_tenant_relations');
mailSame([], $recipients(2), 'Further tenant without own customer manager notifies nobody (no fallback to the legacy owner)');
$pdo->exec('UPDATE offers SET tenant_id=NULL WHERE id=21');
mailSame(['joerg@example.test'], Notice::notify($pdo, 'customer_offer_created', 21, 1, '', new RecordingOfferTransport()), 'Records without tenant keep the previous behaviour');
echo "PASS: customer activity notices per tenant (legacy owner column, further tenant relation, no cross-tenant fallback, untenanted unchanged).\n";
