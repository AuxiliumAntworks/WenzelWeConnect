<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_einwegpalette_import_test.php';
require_once __DIR__.'/support/freight_matrix_owned.php';
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixParser;
use App\Services\ZoneModelService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
euroAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
euroAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
euroAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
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
    freightOwnedSchema($pdo);
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $input = euroInput();
    $snapshot = static fn(): array => $pdo->query('SELECT r.pallet_count,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.pallet_count,z.zone_number')->fetchAll();
    $first = $service->import($pdo, 1, $input, true, true, 'Synthetic origin');
    euroAssert($first['rows'] === 6 && $first['prices'] === 36 && $first['zones'] === 6 && $first['zone_model_action'] === 'none' && $first['zone_model_id'] === 0, 'Saved matrix dimensions differ.'); // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell.
    $stored = $snapshot();
    foreach ($stored as $cell) {
        euroAssert((float)$cell['net_price'] === euroPrices()[(int)$cell['pallet_count']-1][(int)$cell['zone_number']-1], 'Saved price changed/divided.');
    }
    foreach ([true, false] as $replace) {
        foreach ([$input, $mergedMarkdown, $mergedTab] as $variant) {
            $again = $service->import($pdo, 1, $variant, $replace, true, 'Synthetic origin');
            euroAssert($again['zone_model_action'] === 'none' && $snapshot() === $stored, // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – 
                'Repeat/replace/update changed matrix or model.');
        }
    }
    $expectedPayload = ZoneModelService::payloadFromValidation(FreightMatrixParser::validate($input), 'Synthetic origin');
    foreach ($expectedPayload['zones'] as $zone => $expected) {
        // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrixzone, nach Wiederholungen nicht doppelt.
        euroAssert(freightSetZoneRanges($pdo, 1, (int)$zone) === $expected['ranges'], 'Stored PLZ differ for zone '.$zone);
    }
    // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – keine zentralen Zonen, eigene Zonen nicht doppelt.
    euroAssert(freightCentralZoneRows($pdo) === 0 && (int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=1')->fetchColumn() === 6, 'Zone model duplicated.');
    $info = freightSetZoneInfo($pdo, 1);
    euroAssert($info['zone_model_name'] === ZoneModelService::suggestedName($expectedPayload) && $info['zone_model_sender_location'] === 'Synthetic origin' && $info['is_parcel_shipping'] === 0, 'Zone model data not stored on the matrix.');
    euroAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_price_rows WHERE weight_from_kg IS NOT NULL OR weight_to_kg IS NOT NULL')->fetchColumn() === 0, '600 kg became a shipment weight tier.');
    try { $service->import($pdo, 1, str_replace('€ 41,06', 'missing', $input)); throw new LogicException('Invalid matrix accepted.'); }
    catch (RuntimeException $e) { euroAssert($snapshot() === $stored, 'Invalid input changed stored matrix.'); }
    euroAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn() === 'DE', 'Unrelated matrix changed.');
    foreach ([true, false, true] as $replace) {
        $updated = $service->import($pdo, 1, euro1100Input(), $replace, true, 'Synthetic origin');
        euroAssert($updated['zone_model_action'] === 'none' && freightCentralZoneRows($pdo) === 0, '1100 kg import duplicated the zone model.'); // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell.
        euroAssert(count($snapshot()) === 36, '1100 kg saved price count differs.');
        foreach ($snapshot() as $cell) {
            euroAssert((float)$cell['net_price'] === euro1100Prices()[(int)$cell['pallet_count']-1][(int)$cell['zone_number']-1], '1100 kg saved price differs.');
        }
    }
    $updatedStored = $snapshot();
    try { $service->import($pdo, 1, str_replace('PLZ 65-69', '', euro1100Input())); throw new LogicException('Invalid shifted matrix accepted.'); }
    catch (RuntimeException $e) { euroAssert($snapshot() === $updatedStored, 'Invalid shifted input changed stored matrix.'); }
    foreach ([true, false, true] as $replace) {
        $updated = $service->import($pdo, 1, einwegInput(), $replace, true, 'Synthetic origin');
        euroAssert($updated['zone_model_action'] === 'none' && freightCentralZoneRows($pdo) === 0, 'Einweg import duplicated the zone model.'); // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell.
        euroAssert(count($snapshot()) === 36, 'Einweg saved price count differs.');
        foreach ($snapshot() as $cell) {
            euroAssert((float)$cell['net_price'] === einwegPrices()[(int)$cell['pallet_count']-1][(int)$cell['zone_number']-1], 'Einweg saved price differs.');
        }
    }
    $einwegStored = $snapshot();
    try { $service->import($pdo, 1, str_replace('€ 50,19', '', einwegInput())); throw new LogicException('Incomplete Einweg matrix accepted.'); }
    catch (RuntimeException $e) { euroAssert($snapshot() === $einwegStored, 'Invalid Einweg input changed stored matrix.'); }
    euroAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn() === 'DE', 'Einweg import changes unrelated matrix.');
    echo "freight_matrix_europallet_storage_test: Euro/Einweg preview/save/reload/replace/update/repeat and PLZ passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
