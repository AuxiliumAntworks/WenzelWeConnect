<?php
declare(strict_types=1);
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
        [$source,$mapping,$basis]=$payload['fixture'];
        $checked=(new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($source)))->validate($mapping,$basis);
        if(in_array($payload['scenario']??'',['image','image_multiline'],true))$checked['source_image']=App\Services\FreightMatrixAiImage::fromBytes(file_get_contents(__DIR__.'/fixtures/'.($payload['scenario']==='image_multiline'?'freight_matrix_ai_multiline.png':'freight_matrix_ai.png')));
        $_POST['matrix_import_price_basis']=$basis;$_POST['excel_matrix_data']=$source;
        $token=App\Services\FreightMatrixAiDraft::remember(1,0,$checked+['source'=>$source,'post'=>$_POST,'snapshot'=>App\Services\FreightMatrixAiDraft::snapshot($pdo,1,0)]);
        $_POST['excel_matrix_data']=$checked['canonical'];$_POST['freight_ai_token']=$token;
        if(($payload['scenario']??'')==='audit_failure')$pdo->exec('RENAME TABLE audit_logs TO audit_logs_disabled');
        if(($payload['scenario']??'')==='revoke')$pdo->exec("UPDATE users SET status='blocked' WHERE id=1");
        if(($payload['scenario']??'')==='tamper')$_POST['freight_sender_country']='DE';
        if(($payload['scenario']??'')==='stale')$pdo->exec('UPDATE offer_freight_tariff_lines SET net_price=123.45 WHERE offer_id=1 AND block_instance_id IS NULL LIMIT 1');

        // Match the real route's already-prepared schema before entering a transaction.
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
        $post=['action'=>'import_offer_excel_matrix','freight_type'=>'piece_goods','freight_destination_country'=>'DE','freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'IBC','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $fixture,string $scenario='')use($post,$database):array{
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(compact('database','post','fixture','scenario'),JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0&&$err==='','Request failed: '.$err.' '.$out);return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };
        $fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true);
        $fixtures['multiline']=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai_multiline.json'),true);
        if(($argv[1]??'')==='captured'){
            $captured=json_decode(file_get_contents($argv[2]??''),true,512,JSON_THROW_ON_ERROR);
            $fixtures['multiline']=[$captured['source'],$captured['mapping'],'FP'];
        }
        foreach(['pallet_vp','ldm','pallet_vp','multiline'] as $index=>$name){
            $r=$request($fixtures[$name],$name==='multiline'?'image_multiline':($index===2?'image':''));check(str_contains($r['url'],'excel_imported=1'),'AI storage failed: '.json_encode($r));
            $prices=$pdo->query('SELECT l.net_price FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY l.pallet_count,z.zone_number')->fetchAll(PDO::FETCH_COLUMN);
            $expected=$name==='ldm'?[50.0,60.0,90.0,96.0]:[45.34,52.0,78.1,90.4];
            if($name==='multiline'){$expected=[];for($t=1;$t<=10;$t++)for($z=1;$z<=6;$z++)$expected[]=30+$t*12+$z+0.37;}
            check(array_map('floatval',$prices)===$expected,'Wrong stored AI prices or double conversion');
            $matrix=$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            check((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id='.(int)$matrix)->fetchColumn()===count($expected),'Missing atomic snapshot');
            check($pdo->query('SELECT s.country_code FROM freight_tariff_sets s JOIN offer_freight_matrices m ON m.source_tariff_set_id=s.id WHERE m.id='.(int)$matrix)->fetchColumn()==='DE','AI destination lost at confirmation/save');
            check($pdo->query('SELECT import_price_basis FROM offer_freight_matrices WHERE id='.(int)$matrix)->fetchColumn()===$fixtures[$name][2],'Snapshot lost explicit source basis');
            check($pdo->query('SELECT s.import_price_basis FROM freight_tariff_sets s JOIN offer_freight_matrices m ON m.source_tariff_set_id=s.id WHERE m.id='.(int)$matrix)->fetchColumn()===$fixtures[$name][2],'Tariff lost explicit source basis');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other offer/block changed');
            if($name==='multiline'){
                parse_str((string)parse_url($r['url'],PHP_URL_QUERY),$query);
                /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix, kein zentrales Zonenmodell */ 
                $modelId=(int)($query['zone_model_id']??0);check($modelId===0&&(int)$pdo->query('SELECT (SELECT COUNT(*) FROM freight_zone_models)+(SELECT COUNT(*) FROM freight_zone_model_zones)+(SELECT COUNT(*) FROM freight_zone_model_plz_ranges)')->fetchColumn()===0,'Central postal model created');
                $actual=$pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to FROM freight_tariff_zones z JOIN freight_tariff_zone_plz_ranges r ON r.zone_id=z.id JOIN offer_freight_matrices m ON m.source_tariff_set_id=z.tariff_set_id WHERE m.id='.(int)$matrix.' ORDER BY z.zone_number,r.plz_from,r.plz_to')->fetchAll();
                $expectedRanges=[];foreach($fixtures['multiline'][1]['zones'] as $zone)foreach($zone['geo_cells'] as $cell)foreach(App\Services\ZoneModelService::parsePostalCodeCell($cell['t']) as $range)$expectedRanges[]=[$zone['zone_number'],$range['from'],$range['to']];
                usort($expectedRanges,static fn($a,$b)=>$a<=>$b);
                check(array_map(static fn($row)=>[(int)$row['zone_number'],$row['plz_from'],$row['plz_to']],$actual)===$expectedRanges,'Postal ranges assigned to wrong zones');
            }

        }
        check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='freight.matrix.ai.imported'")->fetchColumn()===4,'Missing import audit');
        $audit=$pdo->query('SELECT new_data FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn();check(!str_contains($audit,'45,34')&&str_contains($audit,'source_sha256'),'Audit contains source or lacks digest');
        check(str_contains($audit,'screenshot')&&str_contains($audit,'image_sha256')&&!str_contains($audit,'data:image'),'Screenshot audit lacks safe image reference');
        $increment=$fixtures['weight'];$increment[1]['tiers'][2]['weight_to_kg']=100;
        $r=$request($increment);check(str_contains($r['url'],'excel_imported=1'),'Weight/additional 100kg import failed: '.urldecode(json_encode($r)));
        $weights=$pdo->query('SELECT r.row_label,r.weight_to_kg,l.net_price FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY r.sort_order,z.zone_number')->fetchAll();
        check(count($weights)===6&&array_map(static fn($row)=>(float)$row['net_price'],$weights)===[50.0,60.0,90.0,96.0,12.0,15.0],'Weight prices altered');
        check($weights[4]['row_label']==='je weitere 100 kg'&&$weights[4]['weight_to_kg']===null,'Increment stored as upper weight bound');
        // The existing offer-owned ab/bis semantics must survive AI import atomically.
        $prefixed=$fixtures['pallet_vp'];$sourceGrid=new App\Services\FreightMatrixAiGrid($prefixed[0]);$cells=$sourceGrid->cells;
        foreach(['ab 1 Box','bis 2 Kiste'] as $i=>$label){$cell=$prefixed[1]['tiers'][$i]['label_cell'];$cells[$cell['r']][$cell['c']]=$label;$prefixed[1]['tiers'][$i]['label_cell']['t']=$label;$prefixed[1]['tiers'][$i]['kind']=$i===0?'quantity_from':'quantity_up_to';}
        $prefixed[0]=implode("\n",array_map(static fn($row)=>implode("\t",$row),$cells));
        $r=$request($prefixed);check(str_contains($r['url'],'excel_imported=1'),'Prefixed quantity import failed');
        $saved=$pdo->query('SELECT pallet_count,from_text,net_price FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY pallet_count,zone_id')->fetchAll();
        check(count($saved)===4,'Wrong prefixed price count');
        foreach($saved as $row)check(str_starts_with($row['from_text'],((int)$row['pallet_count']===1?'ab ':'bis ')),'Saved quantity prefix lost');
        check(array_map(static fn($r)=>(float)$r['net_price'],$saved)===[45.34,52.0,78.1,90.4],'Prefixes altered existing price calculation');
        // Nutzerentscheidung 26.11.2026: „je <Lademittel>“ in der Quelle wird als Kennzeichnung je Zeile gespeichert.
        $perUnit=$fixtures['pallet_vp'];$cells=(new App\Services\FreightMatrixAiGrid($perUnit[0]))->cells;
        foreach(['ab 1 Box je Box','bis 2 Kiste'] as $i=>$label){$cell=$perUnit[1]['tiers'][$i]['label_cell'];$cells[$cell['r']][$cell['c']]=$label;$perUnit[1]['tiers'][$i]['label_cell']['t']=$label;$perUnit[1]['tiers'][$i]['kind']=$i===0?'quantity_from':'quantity_up_to';}
        $perUnit[0]=implode("\n",array_map(static fn($row)=>implode("\t",$row),$cells));
        $r=$request($perUnit);check(str_contains($r['url'],'excel_imported=1'),'Per-unit quantity import failed: '.urldecode(json_encode($r)));
        $saved=$pdo->query('SELECT pallet_count,from_text,net_price FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY pallet_count,zone_id')->fetchAll();
        foreach($saved as $row)check(App\Services\OfferFreightRowLabelService::isPerUnit($row['from_text'])===((int)$row['pallet_count']===1),'„je“ not stored per row: '.$row['from_text']);
        check(array_map(static fn($r)=>(float)$r['net_price'],$saved)===[45.34,52.0,78.1,90.4],'Per-unit marking altered prices');
        $snapshot=static function()use($pdo):array{$out=[];foreach(['freight_tariff_sets','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_cells','audit_logs'] as $table)$out[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();return $out;};
        foreach(['tamper','revoke','audit_failure'] as $scenario){
            $before=$snapshot();$r=$request($fixtures['pallet_vp'],$scenario);
            if($scenario==='audit_failure')$pdo->exec('RENAME TABLE audit_logs_disabled TO audit_logs');
            if($scenario==='revoke')$pdo->exec("UPDATE users SET status='active' WHERE id=1");
            check(str_contains($r['url'],'excel_import_error='),'Rejected import reported success');check($snapshot()===$before,'Failed AI import partially committed: '.$scenario);
            check($r['draft']['excel_matrix_data']===$fixtures['pallet_vp'][0],'Original AI source lost on failure');
        }
        $r=$request($fixtures['pallet_vp'],'stale');check(str_contains($r['url'],'excel_import_error='),'Stale preview imported');
        check((int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL AND net_price=123.45')->fetchColumn()===1,'Concurrent edit overwritten');
        echo "AI import MariaDB: reviewed FP/VP/LDM data, free colli captions and persisted ab/bis and „je“, kg tiers and additional 100kg, repeated import, unchanged other blocks, atomic snapshot/audit, revoked access, tampering, concurrent edit and complete rollback passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
