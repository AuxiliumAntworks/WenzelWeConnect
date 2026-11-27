<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_single_price_import_test.php';
require_once __DIR__.'/support/freight_matrix_owned.php';
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixParser;
use App\Services\ZoneModelService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
singleAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
singleAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
singleAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
$database = 'weconnect_matrix_block_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $sql = file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql');
    foreach (App\Database\MigrationRunner::splitStatements($sql) as $statement) {
        if (preg_match('/^CREATE TABLE IF NOT EXISTS freight_tariff_/i', ltrim($statement))) { $pdo->exec($statement); }
    }
    $pdo->exec('ALTER TABLE freight_tariff_sets ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30) NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3) NULL, ADD weight_to_kg DECIMAL(12,3) NULL, ADD info_text TEXT NULL');
    $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2), name VARCHAR(180), sender_location_label VARCHAR(180), description TEXT, is_active INT, sort_order INT, created_by INT, updated_by INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY, zone_model_id INT, zone_number INT, zone_name VARCHAR(120), description TEXT, sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY, zone_id INT, plz_from VARCHAR(12), plz_to VARCHAR(12), label VARCHAR(120), sort_order INT, created_at DATETIME, updated_at DATETIME)');
    freightOwnedSchema($pdo); /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $input = singleInput();
    $snapshot = static fn(): array => $pdo->query('SELECT r.pallet_count,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.pallet_count,z.zone_number')->fetchAll();
    $foreign = $service->completePreviewCountry($pdo, 2, FreightMatrixParser::validate($input));
    singleAssert($foreign['country_code'] === 'DE', 'AT in ignored title overrode selected DE matrix.');
    $explicit = FreightMatrixParser::validate($input); $explicit['country_code'] = 'CH';
    singleAssert($service->completePreviewCountry($pdo, 2, $explicit) === $explicit, 'Explicit country overwritten.');
    $first = $service->import($pdo, 1, $input, true, true, 'Synthetic origin');
    singleAssert($first['rows'] === 1 && $first['prices'] === 6 && $first['zones'] === 6 && $first/* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */ ['zone_model_action'] === 'none', 'Saved matrix dimensions differ.');
    $stored = $snapshot();
    foreach ($stored as $cell) {
        singleAssert((float)$cell['net_price'] === singlePrices()[(int)$cell['zone_number']-1], 'Saved price changed/divided.');
    }
    foreach ([true, false] as $replace) {
        foreach ([$input, $withoutTitle, $markdown, $quantityInput, $quantityMarkdown] as $variant) {
            $again = $service->import($pdo, 1, $variant, $replace, true, 'Synthetic origin');
            singleAssert($again/* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */ ['zone_model_action'] === 'none' && $snapshot() === $stored, 'Repeat/replace/update changed matrix or model.');
        }
    }
    $preview = $service->completePreviewCountry($pdo, 1, FreightMatrixParser::validate($input));
    singleAssert($preview['country_code'] === 'AT', 'Preview did not use selected matrix country.');
    $expectedPayload = ZoneModelService::payloadFromValidation($preview, 'Synthetic origin');
    foreach ($expectedPayload['zones'] as $zone => $expected) {
        /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */ 
        singleAssert(freightSetZoneRanges($pdo, 1, (int)$zone) === $expected['ranges'], 'Stored PLZ differ for zone '.$zone);
    }
    singleAssert(/* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */ freightCentralZoneRows($pdo) === 0 && (int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=1')->fetchColumn() === 6, 'Zone model duplicated.');
    singleAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_price_rows WHERE weight_from_kg IS NOT NULL OR weight_to_kg IS NOT NULL')->fetchColumn() === 0, '300 kg from ignored title became a weight tier.');
    try { $service->import($pdo, 1, str_replace('€ 25,00', 'missing', $input)); throw new LogicException('Invalid matrix accepted.'); }
    catch (RuntimeException $e) { singleAssert($snapshot() === $stored, 'Invalid input changed stored matrix.'); }
    singleAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn() === 'DE', 'Unrelated matrix changed.');
    echo "freight_matrix_single_price_storage_test: preview/save/reload/replace/update/repeat and PLZ passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
