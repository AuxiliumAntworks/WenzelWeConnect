<?php
declare(strict_types=1);
// Nutzerentscheidung 09.11.2026: free-text zones from every zone import format are
// stored as text zones (zone names, no PLZ ranges); clear PLZ keep their ranges.
// Runs only against the isolated synthetic MariaDB (tools/local-test, *-matrix-block).
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixImportService;
require_once __DIR__.'/support/freight_matrix_owned.php';

function current_user_id(): int { return 1; }
function zoneStoreAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
zoneStoreAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
zoneStoreAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
zoneStoreAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
$database = 'weconnect_zone_text_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $statement) {
        if (preg_match('/^CREATE TABLE IF NOT EXISTS freight_tariff_/i', ltrim($statement))) { $pdo->exec($statement); }
    }
    $pdo->exec('ALTER TABLE freight_tariff_sets ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30) NULL, ADD import_price_basis VARCHAR(2) NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3) NULL, ADD weight_to_kg DECIMAL(12,3) NULL, ADD info_text TEXT NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $statement) { $pdo->exec($statement); }
    $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY, name VARCHAR(120) NULL, short_label VARCHAR(40) NULL)');
    $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2), name VARCHAR(180), sender_location_label VARCHAR(180), description TEXT, is_parcel_shipping INT DEFAULT 0, is_active INT, sort_order INT, created_by INT, updated_by INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY, zone_model_id INT, zone_number INT, zone_name VARCHAR(120), description TEXT, sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY, zone_id INT, plz_from VARCHAR(12), plz_to VARCHAR(12), label VARCHAR(120), sort_order INT, created_at DATETIME, updated_at DATETIME)');
    freightOwnedSchema($pdo);
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Pallet tier','AT',NOW(),NOW()),(2,'Parcel','AT',NOW(),NOW()),(3,'Single price','AT',NOW(),NOW()),(4,'Parcel PLZ','AT',NOW(),NOW()),(5,'Untouched','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $zones = static fn(int $set): array => $pdo->query('SELECT zone_number,zone_name FROM freight_tariff_zones WHERE tariff_set_id='.$set.' ORDER BY zone_number')->fetchAll(PDO::FETCH_KEY_PAIR);
    // PLZ ranges of a matrix: its own ranges plus those of its assigned zone model.
    $ranges = static fn(int $set): int => (int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id WHERE z.tariff_set_id='.$set)->fetchColumn()
        + (int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id JOIN freight_tariff_sets s ON s.zone_model_id=z.zone_model_id WHERE s.id='.$set)->fetchColumn();
    $prices = static fn(int $set): array => array_map('floatval', $pdo->query('SELECT p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id WHERE r.tariff_set_id='.$set.' ORDER BY r.id,z.zone_number')->fetchAll(PDO::FETCH_COLUMN));

    // Original user table: „bis 33 Eup“, text zones, two lines in zone 3.
    $user = "\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\n\tBilla 2355 Wr.Neudorf\tBilla 4694 Ohlsdorf\tSpar 4600 Wels\tSpar 3100 St.Pölten\tSpar Ebergassing\n\t\t\tSpar 4614 Marchtrenk\t\t\nbis 33 Eup\t€ 545,00\t€ 685,00\t€ 685,00\t€ 595,00\t€ 545,00\n";
    $result = $service->import($pdo, 1, $user, true, true, 'Synthetic origin', 'VP');
    zoneStoreAssert($result['zones'] === 5 && $result['prices'] === 5, 'User table dimensions.');
    zoneStoreAssert($zones(1) === [1=>'Billa 2355 Wr.Neudorf', 2=>'Billa 4694 Ohlsdorf', 3=>'Spar 4600 Wels, Spar 4614 Marchtrenk', 4=>'Spar 3100 St.Pölten', 5=>'Spar Ebergassing'], 'User table zone names.');
    zoneStoreAssert($ranges(1) === 0 && $prices(1) === [545.0, 685.0, 685.0, 595.0, 545.0], 'User table PLZ/prices.');
    zoneStoreAssert($pdo->query('SELECT row_label FROM freight_tariff_price_rows WHERE tariff_set_id=1')->fetchColumn() === 'bis 33 Pal.', 'Eup tier label.');

    // Parcel prices with text zones (previously „Ungültiger PLZ-Bereich“).
    $parcel = "\tZone 1\tZone 2\n\tBilla Wr.Neudorf\tSpar Wels\nbis 5 kg\t5,00 €\t6,00 €\nbis 10 kg\t7,00 €\t8,00 €";
    $result = $service->import($pdo, 2, $parcel, true, true, 'Synthetic origin', 'PP');
    zoneStoreAssert($zones(2) === [1=>'Billa Wr.Neudorf', 2=>'Spar Wels'] && $ranges(2) === 0 && $prices(2) === [5.0, 6.0, 7.0, 8.0], 'Parcel text zones stored.');
    // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – Paketversand an der Matrix, kein zentrales Zonenmodell.
    zoneStoreAssert(freightSetZoneInfo($pdo, 2)['is_parcel_shipping'] === 1, 'Parcel model flag lost.');
    $model = (int)$result['zone_model_id'];
    zoneStoreAssert($model === 0 && freightCentralZoneRows($pdo) === 0 && $service->import($pdo, 2, $parcel, true, true, 'Synthetic origin', 'PP')['zone_model_id'] === 0 && $zones(2) === [1=>'Billa Wr.Neudorf', 2=>'Spar Wels'] && freightCentralZoneRows($pdo) === 0, 'Text model not reused on repeat.');

    // Single price row with text zones.
    $single = "\tZone 1\tZone 2\n\tBilla Wr.Neudorf\tSpar Wels\n1 HP\t€ 545,00\t€ 685,00";
    $service->import($pdo, 3, $single, true, true, 'Synthetic origin', 'FP');
    zoneStoreAssert($zones(3) === [1=>'Billa Wr.Neudorf', 2=>'Spar Wels'] && $ranges(3) === 0 && $prices(3) === [545.0, 685.0], 'Single price text zones stored.');

    // Clear PLZ still become postal ranges.
    $service->import($pdo, 4, str_replace("\tBilla Wr.Neudorf\tSpar Wels", "\t80xx-81xx\t9xxx", $parcel), true, true, 'Synthetic origin', 'PP');
    zoneStoreAssert($ranges(4) === 2 && $prices(4) === [5.0, 6.0, 7.0, 8.0], 'Parcel PLZ ranges lost.');

    zoneStoreAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=5')->fetchColumn() === 'DE' && $zones(5) === [], 'Unrelated matrix changed.');

    // Nutzerauftrag 09.11.2026: „Hinweis“ column (migration 491).
    $hinted = "\tZone 1\tHinweis\n\tÖsterreich\t\nbis 12 Pal.\t€ 721,00\t1/4 LKW\nbis 24 Pal.\t€ 1.081,50\t1/2 LKW\nbis 48 Pal.\t€ 1.802,50\tKomplett LKW";
    $state = static fn(): array => $pdo->query('SELECT * FROM freight_tariff_price_rows ORDER BY id')->fetchAll();
    $before = $state();
    try { $service->import($pdo, 1, $hinted, true, true, 'Synthetic origin', 'VP'); throw new LogicException('Hint import without migration accepted.'); }
    catch (RuntimeException $e) { zoneStoreAssert(str_contains($e->getMessage(), 'Migration 491') && $state() === $before, 'Missing migration not reported atomically: '.$e->getMessage()); }
    $migration = file_get_contents(dirname(__DIR__).'/_database/migrations/491_freight_matrix_row_hints.sql');
    $pdo->exec('CREATE TABLE offer_freight_matrix_rows (id INT AUTO_INCREMENT PRIMARY KEY, offer_matrix_id INT NOT NULL, source_price_row_id INT NULL, row_label VARCHAR(255) NOT NULL, pallet_count INT NULL, sort_order INT NOT NULL DEFAULT 100)');
    foreach ([1, 2] as $run) {
        foreach (App\Database\MigrationRunner::splitStatements($migration) as $statement) { $pdo->exec($statement); }
    }
    App\Core\DatabaseSchema::forget($pdo); // DDL on a plain PDO connection (production runs it in tools/migrate.php).
    zoneStoreAssert(App\Core\DatabaseSchema::hasColumn($pdo, 'freight_tariff_price_rows', 'hint_text') && App\Core\DatabaseSchema::hasColumn($pdo, 'offer_freight_matrix_rows', 'hint_text'), 'Migration 491 columns missing.');
    zoneStoreAssert($state() === array_map(static fn(array $row): array => $row + ['hint_text'=>null], $before), 'Migration 491 changed existing rows.');
    $service->import($pdo, 1, $hinted, true, true, 'Synthetic origin', 'VP');
    $hints = static fn(int $set): array => $pdo->query('SELECT row_label,hint_text FROM freight_tariff_price_rows WHERE tariff_set_id='.$set.' ORDER BY sort_order')->fetchAll(PDO::FETCH_KEY_PAIR);
    zoneStoreAssert($hints(1) === ['bis 12 Pal.'=>'1/4 LKW', 'bis 24 Pal.'=>'1/2 LKW', 'bis 48 Pal.'=>'Komplett LKW'], 'Hints not stored.');
    zoneStoreAssert($pdo->query("SELECT info_text FROM freight_tariff_price_rows WHERE tariff_set_id=1 AND row_label='bis 12 Pal.'")->fetchColumn() === 'Pauschalpreis bis zur angegebenen Menge', 'Info overwritten by hint.');
    // Re-import without the hint column (prices only) keeps manually maintained hints.
    $service->import($pdo, 1, str_replace(["\tHinweis", "\t1/4 LKW", "\t1/2 LKW", "\tKomplett LKW", "\tÖsterreich\t"], ['', '', '', '', "\tÖsterreich"], $hinted), false, true, 'Synthetic origin', 'VP');
    zoneStoreAssert($hints(1) === ['bis 12 Pal.'=>'1/4 LKW', 'bis 24 Pal.'=>'1/2 LKW', 'bis 48 Pal.'=>'Komplett LKW'], 'Import without hint column cleared hints.');
    echo "Zone text storage: user table, parcel and single-price text zones, no central model, PLZ kept for clear ranges, hints with migration 491 passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
