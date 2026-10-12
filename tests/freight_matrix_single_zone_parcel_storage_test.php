<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_single_zone_parcel_test.php';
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
    $service=new FreightMatrixImportService();
    $snapshot=static fn():array=>$pdo->query('SELECT r.pallet_count,r.weight_from_kg,r.weight_to_kg,r.row_label,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.sort_order,z.zone_number')->fetchAll();
    $r=$service->import($pdo,1,singleZoneParcelInput(),true,true,'Synthetic origin','PP');
    parcelAssert($r['rows']===7&&$r['zones']===1&&$r['prices']===7&&$r['parcel_shipping'],'Wrong saved dimensions/basis.');
    parcelAssert($r['zone_model_action']==='none'&&$r['zone_model_id']===0,'Geographic model invented.');
    $stored=$snapshot();
    foreach($stored as $i=>$cell){parcelAssert((int)$cell['pallet_count']===1&&(int)$cell['zone_number']===1&&$cell['weight_from_kg']===null&&(float)$cell['weight_to_kg']===parcelWeights()[$i],'Stored weight/zone differs.');parcelAssert((float)$cell['net_price']===parcelPrices()[$i]&&$cell['row_label']==='bis '.str_replace('.',',',(string)parcelWeights()[$i]).' kg','Stored package price/label differs.');}
    foreach([false,true] as $replace)foreach([singleZoneParcelInput(),$singleZoneTsv] as $variant){$service->import($pdo,1,$variant,$replace,true,'Synthetic origin','PP');parcelAssert($snapshot()===$stored,'Repeat/update changed data.');}
    try{$service->import($pdo,1,str_replace('10,64 €','bad',singleZoneParcelInput()),true,true,'Synthetic origin','PP');throw new LogicException('Bad input accepted.');}catch(RuntimeException $e){parcelAssert($snapshot()===$stored,'Bad input changed data.');}
    parcelAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_models')->fetchColumn()===0,'Model created without PLZ.');
    parcelAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_plz_ranges')->fetchColumn()===0,'PLZ invented.');
    parcelAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn()==='DE','Unrelated matrix changed.');
    echo "Single-zone parcel storage: seven prices/weights, no PLZ/model, save/reload/update/replace/repeat and invalid input passed\n";
}finally{(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`');}
