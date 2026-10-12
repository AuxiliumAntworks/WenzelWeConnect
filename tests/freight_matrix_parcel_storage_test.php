<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_parcel_import_test.php';
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixParser;
use App\Services\ZoneModelService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
parcelAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
parcelAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
parcelAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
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
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $statement) { $pdo->exec($statement); }
    $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2), name VARCHAR(180), sender_location_label VARCHAR(180), description TEXT, is_parcel_shipping INT DEFAULT 0, is_active INT, sort_order INT, created_by INT, updated_by INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY, zone_model_id INT, zone_number INT, zone_name VARCHAR(120), description TEXT, sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY, zone_id INT, plz_from VARCHAR(12), plz_to VARCHAR(12), label VARCHAR(120), sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $snapshot = static fn(): array => $pdo->query('SELECT r.pallet_count,r.weight_from_kg,r.weight_to_kg,r.row_label,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.sort_order,z.zone_number')->fetchAll();
    $preview=$service->completePreviewCountry($pdo,2,App\Services\FreightMatrixImportSelection::validate(parcelInput(),'PP'));
    parcelAssert($preview['country_code']==='DE','Country must come from selected matrix.');
    $first=$service->import($pdo,1,parcelInput(),true,true,'Synthetic origin','PP');
    parcelAssert($first['rows']===7&&$first['zones']===5&&$first['prices']===35&&$first['parcel_shipping_marked'],'Package dimensions/marker differ.');
    $stored=$snapshot();
    foreach($stored as $i=>$cell){
        $tier=intdiv($i,5);
        parcelAssert((int)$cell['pallet_count']===1&&$cell['weight_from_kg']===null&& (float)$cell['weight_to_kg']===parcelWeights()[$tier], 'Stored package weight/quantity differs.');
        parcelAssert((float)$cell['net_price']===parcelPrices()[$tier], 'Stored package price differs.');
        parcelAssert($cell['row_label']==='bis '.str_replace('.',',',(string)parcelWeights()[$tier]).' kg', 'Stored tier label differs.');
    }
    foreach([true,false] as $replace)foreach([parcelInput(),$aligned,$markdown] as $variant){
        $repeat=$service->import($pdo,1,$variant,$replace,true,'Synthetic origin','PP');
        parcelAssert($repeat['zone_model_action']==='matched'&&$snapshot()===$stored,'Repeated import changes tiers or duplicates model.');
    }
    foreach(parcelRanges() as $zone=>$ranges){
        $stmt=$pdo->prepare('SELECT r.plz_from,r.plz_to FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE z.zone_number=? ORDER BY r.sort_order,r.id');
        $stmt->execute([$zone]);
        parcelAssert($stmt->fetchAll(PDO::FETCH_NUM)===$ranges,'Stored postal ranges differ: '.$zone);
    }
    foreach([str_replace('12,45 €','',$input),str_replace('bis 5 kg','bis 3 kg',$input),str_replace('80xx-81xx','',$input)] as $invalid){
        try{$service->import($pdo,1,$invalid,true,true,'Synthetic origin','PP');throw new LogicException('Invalid import accepted.');}
        catch(RuntimeException $e){parcelAssert($snapshot()===$stored,'Invalid import changed stored data.');}
    }
    parcelAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_zones')->fetchColumn()===5,'Zone model duplicated.');
    parcelAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn()==='DE','Unrelated matrix changed.');
    echo "freight_matrix_parcel_storage_test: preview, 35 saved/reloaded prices, 7 weights, PLZ, replace/update/repeat and invalid inputs passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
