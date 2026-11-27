<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_ibc_ldm_import_test.php';
require_once __DIR__.'/support/freight_matrix_owned.php';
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
    $pdo->exec('ALTER TABLE freight_tariff_sets ADD import_price_basis VARCHAR(2) NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3) NULL, ADD weight_to_kg DECIMAL(12,3) NULL, ADD info_text TEXT NULL');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
    foreach (App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $statement) { $pdo->exec($statement); }
    $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
    $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180))');
    $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY, country_code CHAR(2), name VARCHAR(180), sender_location_label VARCHAR(180), description TEXT, is_parcel_shipping INT DEFAULT 0, is_active INT, sort_order INT, created_by INT, updated_by INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY, zone_model_id INT, zone_number INT, zone_name VARCHAR(120), description TEXT, sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY, zone_id INT, plz_from VARCHAR(12), plz_to VARCHAR(12), label VARCHAR(120), sort_order INT, created_at DATETIME, updated_at DATETIME)');
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service=new FreightMatrixImportService();
    $snapshot=static fn():array=>$pdo->query('SELECT r.row_label,r.pallet_count,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.sort_order,z.zone_number')->fetchAll();
    foreach(['FP','VP'] as $basis){
        $first=$service->import($pdo,1,ibcLdmInput(),true,true,'Synthetic origin',$basis);
        parcelAssert($first['rows']===2&&$first['prices']===4&&$first['zones']===2,'Stored dimensions differ.');
        $stored=$snapshot();
        foreach($stored as $i=>$cell){$tier=intdiv($i,2);$measure=[6.0,13.6][$tier];
            parcelAssert($cell['row_label']===str_replace('.',',',(string)$measure).' LDM','Stored decimal label lost.');
            parcelAssert((float)$cell['net_price']===round(ibcLdmPrices()[$tier][(int)$cell['zone_number']-1],2),'Stored price differs.');
        }
        foreach([false,true] as $replace)foreach([ibcLdmInput(),str_replace("\t",';',ibcLdmInput())] as $variant){
            $repeat=$service->import($pdo,1,$variant,$replace,true,'Synthetic origin',$basis);
            /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell, PLZ an der eigenen Matrix */ parcelAssert($repeat['zone_model_action']==='none'&&$snapshot()===$stored,'Repeat/update changes price or zone model.');
        }
        try{$service->import($pdo,1,str_replace('6,0 ldm','6,0 kg',ibcLdmInput()),true,true,'Synthetic origin',$basis);throw new LogicException('Mixed units accepted.');}
        catch(RuntimeException $e){parcelAssert($snapshot()===$stored,'Invalid input changed data.');}
    }
    foreach([1=>[['3151','3151']],2=>[['5280','5280']]] as $zone=>$ranges){
        /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell, PLZ an der eigenen Matrix */ $stmt=$pdo->prepare('SELECT r.plz_from,r.plz_to FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id WHERE z.tariff_set_id=1 AND z.zone_number=? ORDER BY r.sort_order,r.id');$stmt->execute([$zone]);
        parcelAssert($stmt->fetchAll(PDO::FETCH_NUM)===$ranges,'Saved PLZ differs.');
    }
    /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell, PLZ an der eigenen Matrix */ parcelAssert(freightCentralZoneRows($pdo)===0&&(int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=1')->fetchColumn()===2,'Duplicated zones.');
    parcelAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn()==='DE','Other matrix changed.');
    echo "IBC LDM storage: 4 prices/labels, PLZ, FP/VP, repeat/update/replace and invalid-input preservation passed\n";
}finally{(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`');}
