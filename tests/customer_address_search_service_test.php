<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\CustomerAddressSearchService as Search;

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, main_customer_number TEXT, street TEXT, zip TEXT, city TEXT, country_code TEXT)');
$pdo->exec('CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY, customer_id INTEGER, address_type TEXT, label TEXT, name TEXT, street TEXT, zip TEXT, city TEXT, country_code TEXT, is_default INTEGER)');
$pdo->exec('CREATE TABLE customer_external_ids (customer_address_id INTEGER, source TEXT, is_active INTEGER, source_customer_number TEXT, external_address_id TEXT)');
$pdo->exec("INSERT INTO customers VALUES (42,'Muster & Partner','K042','Teststraße 1','01234','Berlin','DE'),(43,'Fremdfirma','K043','Fremdstraße 9','8010','Graz','AT'),(44,'Ohne Adresse','K044','','','','AT')");
$check = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
foreach (['', 'Berlin', '01234', 'Teststraße', 'Muster', 'K042', 'DE', 'Hauptadresse'] as $query) {
    $items = Search::search($pdo, $query, 42);
    $check(count($items) === 1 && $items[0]['id'] === 'main-42', 'Main address missing for '.$query);
    $check($items[0]['zip'] === '01234' && $items[0]['country'] === 'DE' && $items[0]['type_label'] === 'Hauptadresse', 'Main address fields changed');
}
$check(Search::search($pdo, 'Fremdfirma', 42) === [], 'Foreign main address leaked');
$check(Search::search($pdo, '', 999) === [], 'Missing customer returned addresses');
$check(Search::search($pdo, '', 44) === [], 'Empty main address returned');
$check(Search::search($pdo, '', 0) === [], 'Unscoped search expanded to main addresses');
$pdo->exec("INSERT INTO customer_addresses VALUES (42,42,'loading','Werk Nord','','Nebenstraße 2','10115','Berlin','DE',1),(43,42,'billing','Rechnung','','X','1','Berlin','DE',0),(44,42,'other','Sonstiges','','X','1','Berlin','DE',0),(45,43,'loading','Fremd','','X','1','Graz','AT',0)");
$pdo->exec("INSERT INTO customer_external_ids VALUES (42,'shippingnet',1,'SN42','EXT42')");
$items = Search::search($pdo, '', 42);
$check(array_column($items, 'id') === ['main-42',42], 'Main and additional address must have distinct IDs; billing/other excluded');
$check($items[1]['name'] === 'Muster & Partner', 'Company fallback lost');
$check(array_column(Search::search($pdo, 'SN42', 42), 'id') === [42], 'External number search changed');
$check(array_column(Search::search($pdo, 'Werk Nord', 42), 'id') === [42], 'Additional address label search changed');
$check(array_column(Search::search($pdo, '', 0), 'id') === [45,42], 'Existing unscoped additional-address search changed');
echo "customer address search service test passed\n";
