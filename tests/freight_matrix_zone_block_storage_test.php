<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_zone_block_import_test.php';
require_once __DIR__.'/support/freight_matrix_owned.php';
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixParser;
use App\Services\ZoneModelService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
blockAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
blockAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
blockAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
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
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $input = blockInput();
    $preview = $service->completePreviewCountry($pdo, 1, FreightMatrixParser::validate($input));
    blockAssert($preview['country_code'] === 'AT' && count(ZoneModelService::payloadFromValidation($preview)['zones']) === 8, 'Preview country/PLZ missing.');
    $foreignPreview = FreightMatrixParser::validate("Land\tDE\n".$input);
    blockAssert($service->completePreviewCountry($pdo, 1, $foreignPreview) === $foreignPreview, 'Explicit country overwritten.');
    $snapshot = static fn(): array => $pdo->query('SELECT r.pallet_count,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.pallet_count,z.zone_number')->fetchAll();
    $first = $service->import($pdo, 1, $input, true, true, 'Synthetic origin');
    blockAssert($first['rows'] === 3 && $first['prices'] === 24 && $first['zones'] === 8 && /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ $first['zone_model_action'] === 'none' && $first['zone_model_id'] === 0, 'Import dimensions/model differ.');
    $stored = $snapshot();
    foreach ($stored as $cell) {
        $row = array_values(array_filter($preview['rows'], static fn(array $row): bool => $row['pallet_count'] === (int)$cell['pallet_count']))[0];
        blockAssert((float)$cell['net_price'] === $row['prices'][(int)$cell['zone_number']], 'Persisted price differs from preview.');
    }
    $again = $service->import($pdo, 1, $input, true, true, 'Synthetic origin');
    /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ blockAssert($again['zone_model_action'] === 'none' && $snapshot() === $stored, 'Repeated import changes prices or duplicates zone model.');
    $service->import($pdo, 1, $input, false, false, 'Synthetic origin');
    blockAssert($snapshot() === $stored, 'Update import duplicates rows or divides prices again.');
    /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ 
    blockAssert(freightCentralZoneRows($pdo) === 0 && (int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=1')->fetchColumn() === 8, 'Zone model duplicated.');
    $ranges = $pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id WHERE z.tariff_set_id=1 AND z.zone_number IN (7,8) ORDER BY z.zone_number')->fetchAll();
    blockAssert($ranges === [['zone_number'=>7,'plz_from'=>'60','plz_to'=>'66'],['zone_number'=>8,'plz_from'=>'67','plz_to'=>'69']], 'Stored PLZ mapping differs.');
    try { $service->import($pdo, 1, str_replace("\t96\t", "\tmissing\t", $input)); throw new LogicException('Invalid import accepted.'); }
    catch (RuntimeException $e) { blockAssert($snapshot() === $stored, 'Invalid import changed stored prices.'); }
    blockAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn() === 'DE', 'Unrelated matrix changed.');
    echo "freight_matrix_zone_block_storage_test: preview, save/reload, replace, update, no central zone model and invalid-input preservation passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
