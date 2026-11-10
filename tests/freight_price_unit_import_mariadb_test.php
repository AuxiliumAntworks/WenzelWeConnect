<?php
declare(strict_types=1);
namespace App\Services {
    function current_user_id(): int { return 1; }
    function redirect(string $url): never {
        echo json_encode(['url'=>$url,'draft'=>$_SESSION['freight_import_draft_1_0'] ?? null,'bulk'=>$_SESSION['freight_bulkiness_1_0_'.(int)($_POST['tariff_set_id']??0)]??null], JSON_THROW_ON_ERROR);
        exit;
    }
}
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
    });
    function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrixdest';
    check(!is_link($runtime) && fileowner($runtime)===posix_geteuid(), 'Unexpected local instance owner.');
    check(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker.');
    $pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
    check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not an isolated database.');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    if (($argv[1]??'')==='request') {
        $payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        check((bool)preg_match('/^weconnect_offer_price_test_[a-f0-9]{12}$/D',$payload['database']),'Unexpected database.');
        $pdo->exec('USE `'.$payload['database'].'`');
        session_start(); $_SESSION['user_id']=1; $_POST=$payload['post'];
        // Match the real route's already-prepared schema before entering a transaction.
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        (new App\Services\OfferFreightSaveService())->handle($pdo,1,11,0);
    }
    $database='weconnect_offer_price_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED)');
        $pdo->exec('INSERT INTO offers VALUES(1,1),(2,2)');
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY,offer_id INT,data_json LONGTEXT,updated_at DATETIME,edit_status VARCHAR(20),updated_by INT)');
        $pdo->exec('INSERT INTO offer_block_instances(id,offer_id) VALUES(22,2),(11,1)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $sql) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (?:freight_tariff_|offer_freight_)/i',ltrim($sql))) { $pdo->exec($sql); }
        }
        $pdo->exec('ALTER TABLE freight_tariff_sets MODIFY tariff_basis VARCHAR(80), ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30), ADD pallet_type_name VARCHAR(255), ADD pallet_length_cm DECIMAL(12,2), ADD pallet_width_cm DECIMAL(12,2), ADD pallet_height_cm DECIMAL(12,2), ADD loading_equipment_code VARCHAR(80), ADD loading_equipment_name VARCHAR(255), ADD max_weight_from_kg DECIMAL(12,2), ADD max_weight_to_kg DECIMAL(12,2), ADD matrix_key VARCHAR(180)');
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3), ADD weight_to_kg DECIMAL(12,3), ADD info_text TEXT');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $sql) { $pdo->exec($sql); }
        $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
        $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180),short_label VARCHAR(80),is_active INT)');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1),('KG','Gewicht in kg','kg',1)");
        $pdo->exec('ALTER TABLE freight_pallet_types ADD length_cm DECIMAL(12,2), ADD width_cm DECIMAL(12,2), ADD sort_order INT DEFAULT 100');
        $pdo->exec("UPDATE freight_pallet_types SET length_cm=120,width_cm=80 WHERE code='EUP'");
        $catalog=App\Services\LoadEquipmentCatalogService::activePalletRows($pdo);
        $eup=array_values(array_filter($catalog,static fn($row)=>$row['code']==='EUP'))[0];
        check((float)$eup['length_cm']===120.0 && (float)$eup['width_cm']===80.0,'Stored catalog dimensions absent');
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'),'freight_type'=>'piece_goods','freight_sender_country'=>'AT','freight_sender_zip'=>'10115','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'IBC','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $post) use($database): array {
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(['database'=>$database,'post'=>$post],JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0 && $err==='', 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };


        $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30))');
        $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'inactive')");
        $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))');
        $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor')");
        $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
        $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,1)');
        $pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))');
        $pdo->exec("INSERT INTO permissions VALUES(1,'offers.edit')");
        $pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT)');
        $pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
        $pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(40),entity_id VARCHAR(40),new_data LONGTEXT,created_at DATETIME)');
        $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(120) PRIMARY KEY,setting_value LONGTEXT,is_active INT)'); // Price-unit catalog read by the import since 09.11.2026.
        $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/408_offer_freight_bulkiness.sql');
        for($repeat=0;$repeat<2;$repeat++)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/431_freight_matrix_price_basis.sql')) as $sql)$pdo->exec($sql);
        // Nutzerentscheidung 09.11.2026: the import price basis fills „Preis der Matrix“ (FP/VP → je Lademittel, PP → je Paket, GW → je Sendung).
        $unit=static fn(): array => App\Services\OfferFreightPriceUnit::snapshot(App\Services\OfferBlockInstanceService::data($pdo,11));
        $prices=static fn(): array => array_map('floatval',$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE block_instance_id=11 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        $otherBlock=$pdo->query('SELECT data_json FROM offer_block_instances WHERE id=22')->fetchColumn();
        $result=$request($post+['matrix_import_price_basis'=>'FP']);check(str_contains($result['url'],'excel_imported=1'),'FP import failed');
        check($unit()===['code'=>'load_unit','label'=>'je Lademittel'],'FP unit wrong: '.json_encode($unit(),JSON_UNESCAPED_UNICODE));
        $fpPrices=$prices();check($fpPrices!==[] && max($fpPrices)>0,'FP prices missing');
        $audit=$pdo->query("SELECT * FROM audit_logs WHERE event_type='offer.freight_price_unit.changed' ORDER BY id DESC LIMIT 1")->fetch();
        $auditData=json_decode((string)$audit['new_data'],true);
        check((int)$audit['user_id']===1 && $auditData['source']==='import' && $auditData['import_price_basis']==='FP' && $auditData['after']['code']==='load_unit' && (int)$auditData['block_instance_id']===11,'Import audit missing');
        $form=App\Services\OfferFreightPriceUnit::form(1,11,App\Services\OfferBlockInstanceService::data($pdo,11),App\Services\FreightPriceUnitCatalog::read($pdo));
        check($form['selected']==='load_unit','Edit form does not preselect the imported unit');
        // Same import again: no duplicate audit row.
        $auditCount=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_price_unit.changed'")->fetchColumn();
        $request($post+['matrix_import_price_basis'=>'FP']);
        check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_price_unit.changed'")->fetchColumn()===$auditCount,'Unchanged unit audited again');
        check($prices()===$fpPrices,'Repeated FP import changed prices');
        // A manual choice is replaced by a new import, prices follow only the existing import rules.
        App\Services\OfferBlockInstanceService::setValue($pdo,11,App\Services\OfferFreightPriceUnit::DATA,['code'=>'kg','label'=>'je kg']);
        $result=$request($post+['matrix_import_price_basis'=>'VP']);check(str_contains($result['url'],'excel_imported=1'),'VP import failed');
        check($unit()===['code'=>'load_unit','label'=>'je Lademittel'],'VP must be labelled per loading unit');
        // Failed import keeps the saved unit (transaction rollback).
        App\Services\OfferBlockInstanceService::setValue($pdo,11,App\Services\OfferFreightPriceUnit::DATA,['code'=>'kg','label'=>'je kg']);
        $result=$request(['excel_matrix_data'=>"kaputt\tohne\nZonen"]+$post+['matrix_import_price_basis'=>'FP']);
        check(!str_contains($result['url'],'excel_imported=1'),'Broken import accepted');
        check($unit()===['code'=>'kg','label'=>'je kg'],'Failed import changed the unit');
        // Direct mapping for PP/GW, catalog labels, deactivated units, missing basis.
        $apply=static function(?string $basis) use($pdo): void { $pdo->beginTransaction(); App\Services\OfferFreightPriceUnit::applyImport($pdo,1,11,$basis,1); $pdo->commit(); };
        $apply('PP');check($unit()===['code'=>'package','label'=>'je Paket'],'PP unit wrong');
        $apply('GW');check($unit()===['code'=>'shipment','label'=>'je Sendung'],'GW unit wrong');
        $apply(null);$apply('XX');check($unit()===['code'=>'shipment','label'=>'je Sendung'],'Unknown basis changed unit');
        $catalog=App\Services\FreightPriceUnitCatalog::defaults();$catalog['load_unit']['label']='je Palette';$catalog['package']['active']=0;
        $pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute([App\Services\FreightPriceUnitCatalog::KEY,json_encode($catalog,JSON_UNESCAPED_UNICODE)]);
        $apply('FP');check($unit()===['code'=>'load_unit','label'=>'je Palette'],'Catalog label not used');
        $apply('PP');check($unit()===['code'=>'','label'=>''],'Inactive unit must not keep the replaced label');
        $failed=false;try{App\Services\OfferFreightPriceUnit::applyImport($pdo,1,11,'FP',1);}catch(LogicException){$failed=true;}
        check($failed,'Write outside transaction accepted');
        $pdo->beginTransaction();App\Services\OfferFreightPriceUnit::applyImport($pdo,2,11,'FP',1);$pdo->commit();
        check($unit()===['code'=>'','label'=>''],'Foreign offer id changed block');
        check($pdo->query('SELECT data_json FROM offer_block_instances WHERE id=22')->fetchColumn()===$otherBlock,'Other offer block modified');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other offer lines modified');
        echo "PASS import price unit: FP/VP/PP/GW mapping, real import request, edit preselection, audit once, manual replaced on re-import, failed import rollback, catalog labels/inactive, transaction guard, offer isolation, unchanged prices\n";
    }finally{$pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
}
