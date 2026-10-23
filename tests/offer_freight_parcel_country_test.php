<?php
declare(strict_types=1);
namespace App\Services {
    function current_user_id(): int { return 1; }
    function redirect(string $url): never {
        echo json_encode(['url'=>$url,'draft'=>$_SESSION['freight_import_draft_1_0'] ?? null], JSON_THROW_ON_ERROR);
        exit;
    }
}
namespace {
    spl_autoload_register(static function(string $class): void {
        if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
    });
    function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-parcel20261020';
    check(!is_link($runtime) && fileowner($runtime)===posix_geteuid(), 'Unexpected local instance owner.');
    check(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing synthetic instance marker.');
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
    check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Not an isolated database.');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    if (($argv[1]??'')==='request') {
        $payload=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        check((bool)preg_match('/^weconnect_offer_price_test_[a-f0-9]{12}$/D',$payload['database']),'Unexpected database.');
        $pdo->exec('USE `'.$payload['database'].'`');
        session_start(); $_POST=$payload['post'];
        // Match the real route's already-prepared schema before entering a transaction.
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        try { (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0); }
        catch (RuntimeException $error) {
            if (empty($payload['expect_error'])) { throw $error; }
            check(!$pdo->inTransaction(), 'Failed request left a transaction open.');
            echo json_encode(['error'=>$error->getMessage()], JSON_THROW_ON_ERROR);exit;
        }
    }
    $database='weconnect_offer_price_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec('CREATE TABLE audit_logs (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(120),ip_address VARCHAR(64),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
        $pdo->exec('CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED)');
        $pdo->exec('INSERT INTO offers VALUES(1,1),(2,2)');
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY)');
        $pdo->exec('INSERT INTO offer_block_instances VALUES(22)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/008_freight_tariff_matrix.sql')) as $sql) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (?:freight_tariff_|offer_freight_)/i',ltrim($sql))) { $pdo->exec($sql); }
        }
        $pdo->exec('ALTER TABLE freight_tariff_sets MODIFY tariff_basis VARCHAR(80), ADD zone_model_id INT NULL, ADD pallet_type_code VARCHAR(30), ADD pallet_type_name VARCHAR(255), ADD pallet_length_cm DECIMAL(12,2), ADD pallet_width_cm DECIMAL(12,2), ADD pallet_height_cm DECIMAL(12,2), ADD loading_equipment_code VARCHAR(80), ADD loading_equipment_name VARCHAR(255), ADD max_weight_from_kg DECIMAL(12,2), ADD max_weight_to_kg DECIMAL(12,2), ADD matrix_key VARCHAR(180)');
        $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD weight_from_kg DECIMAL(12,3), ADD weight_to_kg DECIMAL(12,3), ADD info_text TEXT');
    $pdo->exec('ALTER TABLE freight_tariff_price_rows ADD INDEX idx_tariff_price_rows_set_pallet (tariff_set_id,pallet_count)');
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/220_freight_matrix_weight_tiers.sql')) as $sql) { $pdo->exec($sql); }
        $pdo->exec('CREATE TABLE freight_countries (code CHAR(2) PRIMARY KEY)');
        $pdo->exec('CREATE TABLE freight_pallet_types (code VARCHAR(30) PRIMARY KEY,name VARCHAR(180),short_label VARCHAR(80),is_active INT)');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1),('PK','Paket','Paket',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/431_freight_matrix_price_basis.sql')) as $sql) { $pdo->exec($sql); }
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'),'freight_type'=>'piece_goods','freight_sender_country'=>'DE','freight_sender_zip'=>'10115','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'IBC','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $post, bool $expectError = false) use($database): array {
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(['database'=>$database,'post'=>$post,'expect_error'=>$expectError],JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0 && ($err==='' || str_contains($err,'synthetic snapshot failure')), 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };


        $source=file_get_contents(__DIR__.'/fixtures/freight_matrix_parcel_country.tsv');
        $post=array_replace($post,['excel_matrix_data'=>$source,'matrix_import_price_basis'=>'PP','freight_load_unit_code'=>'PK','freight_sender_country'=>'AT','freight_weight_to'=>'15','freight_length_cm'=>'262','freight_width_cm'=>'95,5','freight_height_cm'=>'2']);
        for($repeat=0;$repeat<2;$repeat++) {
            $result=$request(array_replace($post,['excel_matrix_data'=>$repeat ? "Tarif für Pakete 262x95,5x2 cm – 15 KG\n".$source : $source]));check(str_contains($result['url'],'excel_imported=1'),'Import failed: '.json_encode($result));
            $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch();$setId=(int)$set['id'];
            check($set['import_price_basis']==='PP', 'Stored parcel price basis differs');
            check((float)$set['pallet_length_cm']===262.0 && (float)$set['pallet_width_cm']===95.5 && (float)$set['pallet_height_cm']===2.0 && (float)$set['max_weight_to_kg']===15.0, 'Manual dimensions/weight lost');
            $rows=$pdo->query('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id='.$setId.' ORDER BY id')->fetchAll();
            $cols=$pdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id='.$setId.' ORDER BY id')->fetchAll();
            $lines=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id')->fetchAll();
            check(count($rows)===1 && $rows[0]['row_label']==='pro Paket' && count($cols)===1 && $cols[0]['zone_name']==='komplett Österreich','Stored labels differ');
            check(count($lines)===1 && (float)$lines[0]['net_price']===28.00 && (float)$lines[0]['net_total']===28.00 && $lines[0]['from_text']==='pro Paket','Offer price/label differs');
            $cells=$pdo->query('SELECT c.price,c.zone_label,r.row_label FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id=(SELECT MAX(id) FROM offer_freight_matrices)')->fetchAll();
            check(count($cells)===1 && (float)$cells[0]['price']===28.00 && $cells[0]['row_label']==='pro Paket' && $cells[0]['zone_label']==='komplett Österreich','Snapshot differs');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Another offer/block changed');
            check((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_model_plz_ranges')->fetchColumn()===0,'Invented postal ranges');
            $prepared=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId),null,[],1);
            $html=App\Views\OfferFreightPdfRenderer::html($prepared);
            check(str_contains($html,'pro Paket') && str_contains($html,'komplett Österreich') && str_contains($html,'28,00'),'PDF lost tariff');
            check(!str_contains($html,'Palettenversand'),'Automatic note inserted');
            if($out=getenv('PARCEL_OUTPUT')) {
                file_put_contents($out.'/prepared.json',json_encode($prepared,JSON_THROW_ON_ERROR));
                file_put_contents($out.'/view.json',json_encode(['set'=>$set,'rows'=>$rows,'zones'=>$cols,'lines'=>$lines],JSON_THROW_ON_ERROR));
                file_put_contents($out.'/matrix.html',$html);
            }
        }
        $snapshot=static function()use($pdo):array{$out=[];foreach(['freight_tariff_sets','freight_tariff_zones','freight_tariff_price_rows','freight_tariff_prices','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;};
        $before=$snapshot();
        foreach([['matrix_import_price_basis'=>'FP'],['freight_load_unit_code'=>'EUP'],['excel_matrix_data'=>str_replace('28,00','28,00 Preis nur gültig in Kombination mit Palettenversand',$source)]] as $change) {
            $result=$request(array_replace($post,$change));check(str_contains($result['url'],'excel_import_error=') && $snapshot()===$before,'Invalid import mutated data');
        }
        $pdo->exec("CREATE TRIGGER parcel_snapshot_fail BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $result=$request($post);check(str_contains($result['url'],'excel_import_error=') && $snapshot()===$before,'Partial import: '.json_encode(['result'=>$result,'changed'=>array_keys(array_filter($snapshot(),static fn($v,$k)=>$v!==$before[$k],ARRAY_FILTER_USE_BOTH))]));$pdo->exec('DROP TRIGGER parcel_snapshot_fail');
        $service=new App\Services\FreightMatrixImportService();
        foreach([false,true] as $replace) {
            $result=$service->import($pdo,$setId,$source,$replace,true,'AT 10115 Synthetischer Ort','PP');
            check($result['rows']===1 && $result['prices']===1,'Repeat import differs');
        }
        $line=$lines[0];
        $request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>[$line['id']=>'11,50']]);
        check((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.(int)$line['id'])->fetchColumn()===11.5,'Edit/reload lost price');
        check($pdo->query('SELECT from_text FROM offer_freight_tariff_lines WHERE id='.(int)$line['id'])->fetchColumn()==='pro Paket','Edit lost parcel label');
        $request(['action'=>'save_line','tariff_set_id'=>$setId,'zone_id'=>$line['zone_id'],'price_row_id'=>$line['price_row_id'],'pallet_count'=>'1','from_text'=>'pro Paket','to_text'=>'komplett Österreich','net_price'=>'28,00','quantity'=>'3']);
        $quantityLine=$pdo->query('SELECT quantity,net_price,net_total FROM offer_freight_tariff_lines WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetch();
        check((float)$quantityLine['quantity']===3.0 && (float)$quantityLine['net_price']===28.00 && (float)$quantityLine['net_total']===84.00,'Parcel quantity calculation changed');
        echo "Parcel offer: import/reload, snapshots, PDF data, edit, repeat/update/replace, foreign block isolation and atomic rollback passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
