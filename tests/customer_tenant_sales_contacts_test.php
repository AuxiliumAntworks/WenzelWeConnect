<?php
declare(strict_types=1);

// Kundenbetreuer aller Mandanten in der Kundenübersicht (Nutzerauftrag 25.11.2026).
$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

use App\Services\CustomerTenantSalesContactsService;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, 'FEHLER: ' . $message . PHP_EOL); exit(1); }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec('CREATE TABLE app_tenants (id INTEGER PRIMARY KEY, code TEXT, name TEXT)');
$pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, mobile TEXT)');
$pdo->exec('CREATE TABLE customer_tenant_relations (tenant_id INTEGER, customer_id INTEGER, default_sales_contact_id INTEGER NULL, PRIMARY KEY(tenant_id, customer_id))');
$pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel','Wenzel Logistics GmbH'),(2,'globalmind','GlobalMind'),(3,'wecombi','WeCombi')");
$pdo->exec("INSERT INTO wenzel_contacts VALUES (1,'Anna Wenzel','anna@example.test',NULL,NULL),(65,'Bernd Global','','+43 1 234',NULL),(70,'Ohne Kontakt',NULL,NULL,NULL)");
// Kunde 10: Wenzel + GlobalMind mit KB, WeCombi ohne KB (wird ausgelassen).
$pdo->exec('INSERT INTO customer_tenant_relations VALUES (2,10,65),(1,10,1),(3,10,NULL)');
// Anderer Kunde darf nicht erscheinen.
$pdo->exec('INSERT INTO customer_tenant_relations VALUES (3,11,70)');

$rows = CustomerTenantSalesContactsService::forCustomer($pdo, 10);
$assert(count($rows) === 2, 'Nur Mandanten mit Kundenbetreuer erwartet, erhalten: ' . count($rows));
$assert($rows[0]['tenant_name'] === 'Wenzel Logistics GmbH' && $rows[1]['tenant_name'] === 'GlobalMind', 'Reihenfolge nach Mandant-ID erwartet.');
$assert($rows[0]['name'] === 'Anna Wenzel' && $rows[0]['contact'] === 'anna@example.test', 'Wenzel-KB mit E-Mail erwartet.');
$assert($rows[1]['name'] === 'Bernd Global' && $rows[1]['contact'] === '+43 1 234', 'Telefon als Ersatz für leere E-Mail erwartet.');

$other = CustomerTenantSalesContactsService::forCustomer($pdo, 11);
$assert(count($other) === 1 && $other[0]['contact'] === '', 'Kontakt ohne Angaben ohne Zusatzzeile erwartet.');
$assert(CustomerTenantSalesContactsService::forCustomer($pdo, 99) === [], 'Kunde ohne Zuordnung liefert leere Liste.');
$assert(CustomerTenantSalesContactsService::forCustomer($pdo, 0) === [], 'Ungültige Kunden-ID liefert leere Liste.');

// Ohne Tabelle (Rollout) keine Ausnahme.
$empty = new PDO('sqlite::memory:');
$empty->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$assert(CustomerTenantSalesContactsService::forCustomer($empty, 10) === [], 'Fehlende Tabellen liefern leere Liste.');

// Verdrahtung: Service liefert, View rendert die Karte im Übersichts-Raster unabhängig vom Mandantenkontext.
$service = file_get_contents($root . '/app/Services/CustomerShowService.php');
$view = file_get_contents($root . '/app/Views/customers/show.php');
$assert(str_contains($service, 'CustomerTenantSalesContactsService::forCustomer($pdo, $id)'), 'CustomerShowService lädt die Kundenbetreuer nicht.');
$cardPos = strpos($view, 'id="customer-tenant-sales-contacts"');
$gridPos = strpos($view, 'w-customer-overview-grid');
$assert($cardPos !== false && $gridPos !== false && $cardPos > $gridPos, 'Karte „Kundenbetreuer“ fehlt im Übersichts-Raster.');
$assert(str_contains($view, 'Kein Kundenbetreuer hinterlegt.'), 'Leerer Zustand fehlt.');

echo "OK customer_tenant_sales_contacts_test\n";
