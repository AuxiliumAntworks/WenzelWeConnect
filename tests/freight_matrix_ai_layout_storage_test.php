<?php
declare(strict_types=1);
/*
 * Nutzerauftrag 09.11.2026 (Konzept Frachtmatrix-Vereinheitlichung, Schritt 6): Speichern des neuen
 * KI-Importablaufs (Lageerkennung, Vertragsversion 3) gegen die isolierte MariaDB „-matrixdest“.
 * Synthetische Daten; der Entwurf entspricht dem Ergebnis von FreightMatrixAiImportController.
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
        check((bool)preg_match('/^weconnect_offer_ai_test_[a-f0-9]{12}$/D',$payload['database']),'Unexpected database.');
        $pdo->exec('USE `'.$payload['database'].'`');
        session_start(); $_SESSION=['user_id'=>1];$_POST=$payload['post'];
        [$source,$layout,$basis,$zoneKind]=$payload['fixture'];
        $preview=(new App\Services\FreightMatrixLayoutImport(new App\Services\FreightMatrixAiGrid($source)))->validate($layout,$basis,$zoneKind);
        check(!empty($preview['ok']),'Synthetic layout invalid: '.implode(' ',$preview['errors']??[]));
        $preview=App\Services\OfferFreightImportCountry::apply($preview,$_POST['freight_destination_country']);
        $_POST['matrix_import_price_basis']=$basis;$_POST['matrix_import_zone_kind']=$zoneKind;$_POST['excel_matrix_data']=$source;
        $result=['preview'=>$preview,'layout'=>$layout,'zone_kind'=>$zoneKind,'price_contract_version'=>3];
        $token=App\Services\FreightMatrixAiDraft::remember(1,0,$result+['source'=>$source,'post'=>$_POST,'snapshot'=>App\Services\FreightMatrixAiDraft::snapshot($pdo,1,0)]);
        $_POST['freight_ai_token']=$token;
        $scenario=$payload['scenario']??'';
        if($scenario==='tamper_preview')$_SESSION['freight_matrix_ai_drafts'][$token]['preview']['rows'][0]['prices'][1]=1.0;
        if($scenario==='tamper_layout')$_SESSION['freight_matrix_ai_drafts'][$token]['layout']['prices'][0]=array_reverse($_SESSION['freight_matrix_ai_drafts'][$token]['layout']['prices'][0]);
        if($scenario==='tamper_context')$_POST['matrix_import_zone_kind']='text';
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0);
    }
    $database='weconnect_offer_ai_test_'.bin2hex(random_bytes(6));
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
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/431_freight_matrix_price_basis.sql')) as $sql)$pdo->exec($sql);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','freight_type'=>'piece_goods','freight_destination_country'=>'DE','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'EUP','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $fixture,string $scenario='')use($post,$database):array{
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(compact('database','post','fixture','scenario'),JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0&&$err==='','Request failed: '.$err.' '.$out);return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };
        $source=(string)file_get_contents(__DIR__.'/fixtures/freight_matrix_sections_synthetic.tsv');
        $zones=[['header'=>null,'cells'=>['R1C2','R2C2']],['header'=>null,'cells'=>['R1C3','R2C3']],['header'=>null,'cells'=>['R1C4']]];
        $parcel=[$source,['zones'=>$zones,'rows'=>[['label'=>['R4C1'],'hint'=>null],['label'=>['R5C1'],'hint'=>null]],'prices'=>[['R4C2','R4C3','R4C4'],['R5C2','R5C3','R5C4']],'ignored'=>[['cells'=>'R6C1:R8C4','reason'=>'Abschnitt Euro Paletten']]],'PP','postal'];
        $pallets=[$source,['zones'=>$zones,'rows'=>[['label'=>['R7C1'],'hint'=>null],['label'=>['R8C1'],'hint'=>null]],'prices'=>[['R7C2','R7C3','R7C4'],['R8C2','R8C3','R8C4']],'ignored'=>[['cells'=>'R4C1:R6C4','reason'=>'Abschnitt Paketpreise']]],'FP','postal'];
        $linePrices=static fn()=>array_map('floatval',$pdo->query('SELECT l.net_price FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY l.id')->fetchAll(PDO::FETCH_COLUMN));
        foreach([['parcel',$parcel,[11.1,11.2,11.3,19.1,19.2,19.3]],['pallets',$pallets,[101.0,102.0,103.0,91.0,92.0,93.0]]] as [$name,$fixture,$expected]){
            $r=$request($fixture);check(str_contains($r['url'],'excel_imported=1'),'Layout import failed ('.$name.'): '.json_encode($r));
            $prices=$linePrices();sort($prices);$sorted=$expected;sort($sorted);
            check($prices===$sorted,'Wrong stored prices ('.$name.'): '.json_encode($prices));
            $matrix=$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            check((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id='.(int)$matrix)->fetchColumn()===count($expected),'Missing atomic snapshot ('.$name.')');
            check($pdo->query('SELECT s.country_code FROM freight_tariff_sets s JOIN offer_freight_matrices m ON m.source_tariff_set_id=s.id WHERE m.id='.(int)$matrix)->fetchColumn()==='DE','Destination lost ('.$name.')');
            check($pdo->query('SELECT import_price_basis FROM offer_freight_matrices WHERE id='.(int)$matrix)->fetchColumn()===$fixture[2],'Snapshot lost explicit basis ('.$name.')');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other offer/block changed');
            /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ 
            parse_str((string)parse_url($r['url'],PHP_URL_QUERY),$query);$modelId=(int)($query['zone_model_id']??0);check($modelId===0&&(int)$pdo->query('SELECT (SELECT COUNT(*) FROM freight_zone_models)+(SELECT COUNT(*) FROM freight_zone_model_zones)+(SELECT COUNT(*) FROM freight_zone_model_plz_ranges)')->fetchColumn()===0,'Central postal zone model created ('.$name.')');
            $ranges=$pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to FROM freight_tariff_zones z JOIN freight_tariff_zone_plz_ranges r ON r.zone_id=z.id JOIN offer_freight_matrices m ON m.source_tariff_set_id=z.tariff_set_id WHERE m.id='.(int)$matrix.' ORDER BY z.zone_number,r.plz_from')->fetchAll();
            check(array_map(static fn($row)=>[(int)$row['zone_number'],$row['plz_from'],$row['plz_to']],$ranges)===[[1,'80','85'],[1,'90','94'],[2,'50','54'],[2,'86','89'],[3,'48','49']],'Postal ranges assigned to wrong zones ('.$name.'): '.json_encode($ranges));
            $labels=$pdo->query('SELECT r.row_label FROM freight_tariff_price_rows r JOIN offer_freight_matrices m ON m.source_tariff_set_id=r.tariff_set_id WHERE m.id='.(int)$matrix.' ORDER BY r.sort_order')->fetchAll(PDO::FETCH_COLUMN);
            check($labels===($name==='parcel'?['bis 3 kg','bis 31,5 kg']:['1 EUP','2 EUP']),'Wrong row labels ('.$name.'): '.json_encode($labels,JSON_UNESCAPED_UNICODE));
        }
        $audit=json_decode((string)$pdo->query("SELECT new_data FROM audit_logs WHERE event_type='freight.matrix.ai.imported' ORDER BY id DESC LIMIT 1")->fetchColumn(),true);
        check(($audit['flow']??'')==='layout'&&($audit['zone_kind']??'')==='postal'&&($audit['price_basis']??'')==='FP','Audit without layout flow: '.json_encode($audit));
        check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='freight.matrix.ai.imported'")->fetchColumn()===2,'Audit count');
        $stored=$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1')->fetchColumn();
        foreach(['tamper_preview','tamper_layout','tamper_context'] as $scenario){
            $r=$request($parcel,$scenario);check(!str_contains($r['url'],'excel_imported=1')&&$r['feedback']!=='','Tampering accepted: '.$scenario.' '.json_encode($r));
            check($pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1')->fetchColumn()===$stored&&$linePrices()===[101.0,102.0,103.0,91.0,92.0,93.0],'Rejected import changed data: '.$scenario);
        }
        echo "AI layout import MariaDB: parcel and pallet sections of one table, PLZ zones without zone numbers, prices unchanged, snapshot/audit, other blocks unchanged, tampering rejected without writes passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
