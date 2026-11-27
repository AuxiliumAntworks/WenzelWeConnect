<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_ewp_text_zones_test.php';
require_once __DIR__.'/support/freight_matrix_owned.php';
use App\Services\FreightMatrixImportService;
use App\Services\FreightMatrixParser;
use App\Services\ZoneModelService;

function current_user_id(): int { return 1; }
$runtime = '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
ewpAssert(!is_link($runtime) && fileowner($runtime) === posix_geteuid(), 'Local instance ownership mismatch.');
ewpAssert(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker missing.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid(posix_geteuid())['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
ewpAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not the isolated synthetic database.');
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
    freightOwnedSchema($pdo);
    $pdo->exec("INSERT INTO freight_tariff_sets(id,name,country_code,created_at,updated_at) VALUES(1,'Synthetic matrix','AT',NOW(),NOW()),(2,'Untouched matrix','DE',NOW(),NOW())");
    $service = new FreightMatrixImportService();
    $state = static function() use ($pdo): array { $out=[];foreach(['freight_tariff_sets','freight_tariff_zones','freight_tariff_zone_plz_ranges','freight_tariff_price_rows','freight_tariff_prices','freight_zone_models','freight_zone_model_zones','freight_zone_model_plz_ranges'] as $t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out; };
    $snapshot = static fn(): array => $pdo->query('SELECT r.pallet_count,r.weight_from_kg,r.weight_to_kg,r.row_label,z.zone_number,z.zone_name,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id ORDER BY r.sort_order,z.zone_number')->fetchAll();
    // A same-origin six-zone PLZ model must not be selected as a shortcut.
    $postal=['country'=>'AT','sender_location_label'=>'Synthetic origin','zones'=>[]];
    foreach(range(1,6) as $n)$postal['zones'][$n]=['number'=>$n,'name'=>'Zone '.$n,'ranges'=>[['from'=>(string)($n*1000),'to'=>(string)($n*1000+99),'label'=>'synthetic']]];
    $postalId=ZoneModelService::createFromImport($pdo,$postal,'Synthetic postal model');
    $postalState=$pdo->query('SELECT * FROM freight_zone_model_plz_ranges ORDER BY id')->fetchAll();
    $before=$state();
    $validation=App\Services\FreightMatrixImportSelection::validate(ewpInput(),'FP');$validation['country_code']='AT';
    $textPayload=ZoneModelService::payloadFromValidation($validation,'Synthetic origin');
    try{ZoneModelService::createFromImport($pdo,$textPayload,'Synthetic postal model');throw new LogicException('Model name collision accepted.');}catch(RuntimeException $e){ewpAssert($state()===$before,'Name collision mutated existing model.');}
    // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – Textzonen brauchen kein Zonenmodell/keinen Absendeort mehr;
    // ohne Erlaubnis zum Anlegen fehlender Zonen bleibt eine leere Matrix weiterhin unverändert.
    try{$service->import($pdo,1,ewpInput(),true,false,'Synthetic origin','FP');throw new LogicException('Missing zones accepted.');}
    catch(RuntimeException $e){ewpAssert($state()===$before,'Failed import changed data.');}
    $centralBefore=freightCentralZoneRows($pdo);
    $withoutSender=$service->import($pdo,1,ewpInput(),true,true,'','FP');
    ewpAssert($withoutSender['zone_model_action']==='none'&&$withoutSender['zone_model_id']===0&&freightCentralZoneRows($pdo)===$centralBefore,'Import without sender created a central model.');
    $first=$service->import($pdo,1,ewpInput(),true,true,'Synthetic origin','FP');
    ewpAssert($first['rows']===2&&$first['zones']===6&&$first['prices']===12&&!$first['parcel_shipping'],'Saved dimensions differ.');
    // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell, Angaben an der Matrix.
    ewpAssert($first['zone_model_action']==='none'&&$first['zone_model_id']===0&&freightCentralZoneRows($pdo)===$centralBefore,'Postal model reused.');
    $info=freightSetZoneInfo($pdo,1);
    ewpAssert($info['zone_model_name']===ZoneModelService::suggestedName($textPayload)&&$info['zone_model_sender_location']==='Synthetic origin'&&$info['is_parcel_shipping']===0,'Zone model data not stored on the matrix.');
    $modelId=0;$stored=$snapshot();
    foreach($stored as $i=>$cell){$tier=intdiv($i,6);$zone=$i%6+1;
        ewpAssert((int)$cell['pallet_count']===1&&$cell['weight_from_kg']===null&&(float)$cell['weight_to_kg']===[100.0,150.0][$tier],'Stored weight/quantity differs.');
        ewpAssert((float)$cell['net_price']===ewpPrices()[$tier][$zone-1]&&$cell['zone_name']===ewpRegions()[$zone],'Stored price/text zone differs.');
        ewpAssert($cell['row_label']==='bis '.[100,150][$tier].' kg','Upper weight label lost.');
    }
    foreach([true,false] as $replace)foreach([ewpInput(),$markdown] as $variant){
        $repeat=$service->import($pdo,1,$variant,$replace,true,'Synthetic origin','FP');
        ewpAssert($repeat['zone_model_id']===$modelId&&$repeat['zone_model_action']==='none'&&$snapshot()===$stored, // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – 
            'Repeated import changes content or model.');
    }
    $repeat=$service->import($pdo,1,ewpInput(),false,false,'Synthetic origin','FP');
    ewpAssert($repeat['zone_model_id']===$modelId&&$snapshot()===$stored,'Existing model requires create option.');
    App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo,1);
    ewpAssert($snapshot()===$stored,'Normal synchronization changes text zones.');
    ewpAssert($pdo->query('SELECT * FROM freight_zone_model_plz_ranges ORDER BY id')->fetchAll()===$postalState,'Existing postal model changed.');
    ewpAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zone_plz_ranges')->fetchColumn()===0,'Text zone got postal ranges.');
    $before=$state();
    try{$service->import($pdo,1,str_replace('24,78 €','',ewpInput()),true,true,'Synthetic origin','FP');throw new LogicException('Invalid price accepted.');}catch(RuntimeException $e){ewpAssert($state()===$before,'Invalid import wrote data.');}
    // Different region names at the same origin create a separate model.
    $other=$service->import($pdo,1,str_replace('Graz','Graz Umgebung',ewpInput()),true,true,'Synthetic origin','FP');
    // Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – andere Regionen ändern nur die Zonennamen der eigenen Matrix.
    ewpAssert($other['zone_model_id']===0&&$other['zone_model_action']==='none'&&freightCentralZoneRows($pdo)===$centralBefore,'Different regions created a central model.');
    ewpAssert($pdo->query('SELECT zone_name FROM freight_tariff_zones WHERE tariff_set_id=1 AND zone_number=1')->fetchColumn()==='Graz Umgebung','Matrix text zone not renamed.');
    // Updating a matrix from postal to text must clear only its old postal matches.
    $zoneId=(int)$pdo->query('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=1 AND zone_number=1')->fetchColumn();
    $pdo->exec("INSERT INTO freight_tariff_zone_plz_ranges(zone_id,country_code,plz_from,plz_to,label,sort_order,created_at,updated_at) VALUES($zoneId,'AT','8000','8199','old range',10,NOW(),NOW())");
    $service->import($pdo,1,ewpInput(),true,true,'Synthetic origin','FP');
    ewpAssert((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_zone_plz_ranges')->fetchColumn()===0,'Stale matrix PLZ retained.');
    ewpAssert($snapshot()===$stored,'Restored text matrix changed prices.');
    // Force a late DB failure: the scoped transaction must roll back model/name/price changes.
    $pdo->exec("CREATE TRIGGER fail_ewp_price BEFORE INSERT ON freight_tariff_prices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
    $before=$state();
    try{$service->import($pdo,1,str_replace('Graz','Late failure region',ewpInput()),true,true,'Synthetic origin','FP');throw new LogicException('DB failure missing.');}catch(PDOException $e){ewpAssert($state()===$before,'Late failure left partial changes.');}
    $pdo->exec('DROP TRIGGER fail_ewp_price');
    ewpAssert($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id=2')->fetchColumn()==='DE','Unrelated matrix changed.');
    echo "EWP storage: 12 prices/weights/regions, no PLZ, no central model, replace/update, synchronization and atomic failure passed\n";
} finally {
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, null);
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
