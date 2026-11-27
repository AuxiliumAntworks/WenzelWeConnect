<?php
declare(strict_types=1);
/*
 * Regel-Erkennung (Nutzerentscheidungen 10.11.2026, _manual/frachtmatrix-regel-erkennung.md): Speichern über
 * „Matrix importieren“ (OfferFreightSaveService, ohne KI) gegen die isolierte MariaDB „-matrixdest“.
 * Anonymisierte Frachtführer-Tabellen aus tests/fixtures/frachtmatrix_regel; keine produktiven Daten.
 */
namespace App\Services {
    function current_user_id(): int { return 1; }
    function redirect(string $url): never {
        parse_str((string)parse_url($url,PHP_URL_QUERY),$query);$feedback=isset($query['excel_import_error'])?OfferFreightImportFeedback::resolve(1,0,$query['excel_import_error']):'';
        echo json_encode(['url'=>$url,'feedback'=>$feedback,'draft'=>$_SESSION['freight_import_draft_1_0'] ?? null], JSON_THROW_ON_ERROR);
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
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
    check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not an isolated database.');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    if (($argv[1]??'')==='request') {
        $payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        check((bool)preg_match('/^weconnect_offer_rule_test_[a-f0-9]{12}$/D',$payload['database']),'Unexpected database.');
        $pdo->exec('USE `'.$payload['database'].'`');
        session_start(); $_SESSION=['user_id'=>1];$_POST=$payload['post'];
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0);
    }
    $database='weconnect_offer_rule_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active')");
        $pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40));INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
        $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT);INSERT INTO user_roles VALUES(1,1)');
        $pdo->exec('CREATE TABLE permissions(id INT,code VARCHAR(80));CREATE TABLE role_permissions(role_id INT,permission_id INT)');
        $pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),new_data TEXT,created_at DATETIME)');
        $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED)');
        $pdo->exec('INSERT INTO offers VALUES(1,1),(2,2)');
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY)');
        $pdo->exec('INSERT INTO offer_block_instances VALUES(22)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $sql) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (?:freight_tariff_|offer_freight_)/i',ltrim($sql))) { $pdo->exec($sql); }
        }
        $pdo->exec('ALTER TABLE freight_tariff_sets MODIFY tariff_basis VARCHAR(80), ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30), ADD pallet_type_name VARCHAR(255), ADD pallet_length_cm DECIMAL(12,2), ADD pallet_width_cm DECIMAL(12,2), ADD pallet_height_cm DECIMAL(12,2), ADD loading_equipment_code VARCHAR(80), ADD loading_equipment_name VARCHAR(255), ADD max_weight_from_kg DECIMAL(12,2), ADD max_weight_to_kg DECIMAL(12,2), ADD matrix_key VARCHAR(180)');
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3), ADD weight_to_kg DECIMAL(12,3), ADD info_text TEXT');
        // Preserve the foreign-key support index while replacing the obsolete 008 quantity uniqueness.
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $sql)$pdo->exec($sql);
        $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
        $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180),short_label VARCHAR(80),is_active INT)');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','',1),('EUP','Europalette','EUP',1),('PAKET','Paket','PK',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/431_freight_matrix_price_basis.sql')) as $sql)$pdo->exec($sql);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $base=['action'=>'import_offer_excel_matrix','freight_type'=>'piece_goods','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'80','freight_height_cm'=>'170','freight_stackable'=>'nein'];
        $request=static function(string $fixture,string $basis,string $unit,string $zoneKind='')use($base,$database):array{
            $post=$base+['excel_matrix_data'=>(string)file_get_contents(__DIR__.'/fixtures/frachtmatrix_regel/'.$fixture.'.tsv'),'matrix_import_price_basis'=>$basis,'freight_load_unit_code'=>$unit]+($zoneKind!==''?['matrix_import_zone_kind'=>$zoneKind]:[]);
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(compact('database','post'),JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0&&$err==='','Request failed: '.$err.' '.$out);return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };
        $latest=static function()use($pdo):array{
            $matrix=(int)$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            $set=(int)$pdo->query('SELECT source_tariff_set_id FROM offer_freight_matrices WHERE id='.$matrix)->fetchColumn();
            return [
                'cells'=>(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id='.$matrix)->fetchColumn(),
                'lines'=>array_map('floatval',$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)),
                'labels'=>$pdo->query('SELECT row_label FROM freight_tariff_price_rows WHERE tariff_set_id='.$set.' ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN),
                'zones'=>$pdo->query('SELECT zone_name FROM freight_tariff_zones WHERE tariff_set_id='.$set.' ORDER BY zone_number')->fetchAll(PDO::FETCH_COLUMN),
                'basis'=>(string)$pdo->query('SELECT import_price_basis FROM offer_freight_matrices WHERE id='.$matrix)->fetchColumn(),
            ];
        };
        $report=[];
        foreach([['01','FP','EUP',''],['02','FP','EUP',''],['04','FP','IBC',''],['06','GW','EUP',''],['07','FP','EUP','']] as [$fixture,$basis,$unit,$kind]){
            $r=$request($fixture,$basis,$unit,$kind);
            check(str_contains($r['url'],'excel_imported=1'),'Import '.$fixture.' fehlgeschlagen: '.json_encode($r,JSON_UNESCAPED_UNICODE));
            $report[$fixture]=$latest()+['url'=>$r['url']];
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Anderer Baustein verändert ('.$fixture.')');
        }
        $expect=static function(string $fixture,int $cells,array $labels,array $zones,array $firstPrices)use($report):void{
            $s=$report[$fixture];
            check($s['cells']===$cells&&count($s['lines'])===$cells,$fixture.': '.$s['cells'].' Zellen/'.count($s['lines']).' Zeilen statt '.$cells);
            check(array_slice($s['labels'],0,count($labels))===$labels,$fixture.': Zeilen '.json_encode($s['labels'],JSON_UNESCAPED_UNICODE));
            check(array_slice($s['zones'],0,count($zones))===$zones,$fixture.': Zonen '.json_encode($s['zones'],JSON_UNESCAPED_UNICODE));
            check(array_slice($s['lines'],0,count($firstPrices))===$firstPrices,$fixture.': Preise '.json_encode(array_slice($s['lines'],0,8)));
        };
        $expect('01',120,['1 EUP','2 EUP','3 EUP'],['Zone 1','Zone 2'],[28.19,38.64,43.87,47.36,49.97,54.33]);
        $expect('02',7,['1 EUP'],['Steiermark, südliches Burgenland','Wien / Nö','OÖ','Kärnten','Salzburg','Tirol','Vorarlberg, Osttirol'],[44.49,73.02,80.42,66.68,87.81,95.21,102.6]);
        $expect('04',20,['1 IBC','bis 3 IBC','bis 5 IBC','ab 6 IBC'],['Untersteiermark','Obersteiermark','Oberösterreich','Wien, Niederösterreich','Rest Österreich'],[38.01,82.24,95.94,81.72,117.93,30.63,55.71]);
        $expect('06',186,['bis 50 kg','bis 100 kg','bis 120 kg'],['8061-8795','10-28, 70-75- 88-94'],[10.9,12.7,15.74,18.77,15.74,8.45]);
        $expect('07',90,['1 EUP','2 EUP'],['Zone 1','Zone 2'],[]);
        foreach(['01'=>'FP','02'=>'FP','04'=>'FP','06'=>'GW','07'=>'FP'] as $fixture=>$basis){check($report[$fixture]['basis']===$basis,$fixture.': Preisbasis nicht übernommen');}
        // 01 mit PLZ: Zonenmodell mit den PLZ-Bereichen aus den mehrzeiligen Kopfzellen (R1, R2); angrenzende Bereiche (49 + 50-57) fasst die bestehende Zonenmodell-Speicherung zusammen.
        /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ 
        parse_str((string)parse_url($report['01']['url'],PHP_URL_QUERY),$query);$modelId=(int)($query['zone_model_id']??0);$setId=(int)($query['tariff_set_id']??0);check($modelId===0&&$setId>0&&(int)$pdo->query('SELECT (SELECT COUNT(*) FROM freight_zone_models)+(SELECT COUNT(*) FROM freight_zone_model_zones)+(SELECT COUNT(*) FROM freight_zone_model_plz_ranges)')->fetchColumn()===0,'01: zentrales Zonenmodell angelegt');
        $ranges=$pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to FROM freight_tariff_zones z JOIN freight_tariff_zone_plz_ranges r ON r.zone_id=z.id WHERE z.tariff_set_id='.$setId.' AND z.zone_number IN (1,4) ORDER BY z.zone_number,r.plz_from')->fetchAll();
        check(array_map(static fn($row)=>[(int)$row['zone_number'],$row['plz_from'],$row['plz_to']],$ranges)===[[1,'74','75'],[1,'80','86'],[4,'20','22'],[4,'38','39'],[4,'41','42'],[4,'47','47'],[4,'49','57']],'01: PLZ-Bereiche falsch: '.json_encode($ranges));
        $stored=$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1')->fetchColumn();
        $r=$request('09','PP','PAKET');
        check(!str_contains($r['url'],'excel_imported=1')&&str_contains($r['feedback'],'Bitte die Tabelle vorbereiten'),'09: Meldung erwartet: '.json_encode($r,JSON_UNESCAPED_UNICODE));
        $r=$request('06','GW','EUP','postal');
        check(!str_contains($r['url'],'excel_imported=1')&&str_contains($r['feedback'],'Zelle C2'),'06/PLZ: Meldung mit Zelle erwartet: '.json_encode($r,JSON_UNESCAPED_UNICODE));
        check(($r['draft']['excel_matrix_data']??'')!=='','06/PLZ: Eingabe nicht erhalten');
        check($pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1')->fetchColumn()===$stored,'Abgelehnter Import hat Daten verändert');
        echo "Regel-Erkennung MariaDB: 01/02/04/06 über „Matrix importieren“ gespeichert, 07 Bestand, 09 und PLZ-Fehler ohne Schreiben, andere Bausteine unverändert\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
