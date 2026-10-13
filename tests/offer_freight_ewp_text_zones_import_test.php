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
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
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
        (new App\Services\OfferFreightSaveService())->handle($pdo,1,0,0);
    }
    $database='weconnect_offer_price_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
    try {
        $pdo->exec('USE `'.$database.'`');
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
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'),'freight_type'=>'piece_goods','freight_sender_country'=>'DE','freight_sender_zip'=>'10115','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'IBC','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $post) use($database): array {
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(['database'=>$database,'post'=>$post],JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0 && $err==='', 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };
        $prices=[[54.97,58.04,68.84,83.43,104.30,119.94],[45.34,52.65,62.18,75.68,94.59,113.50],[39.66,52.49,55.90,75.46,94.32,113.18],[34.00,49.95,53.40,71.80,89.75,107.71],[28.51,49.90,52.96,71.73,89.66,107.59],[26.18,42.88,50.01,61.64,77.05,92.46]];
        foreach(['FP','VP','VP','FP'] as $basis) {
            $result=$request($post+['matrix_import_price_basis'=>$basis]);
            check(str_contains($result['url'],'excel_imported=1') && $result['draft']===null,'Import failed: '.$result['url']);
            $rows=$pdo->query('SELECT l.pallet_count,z.zone_number,l.net_price FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY l.pallet_count,z.zone_number')->fetchAll();
            check(count($rows)===36,'Wrong offer price count.');
            foreach($rows as $row) { $qty=(int)$row['pallet_count'];check((float)$row['net_price']===round($prices[$qty-1][(int)$row['zone_number']-1]/($basis==='VP'?$qty:1),2),'Wrong stored offer price or double conversion.'); }
            $matrix=$pdo->query('SELECT * FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetch();
            check($matrix['load_unit_code']==='IBC'&&(float)$matrix['height_cm']===140.0&&(float)$matrix['weight_to_kg']===900.0,'Title overwrote selected offer data.');
            $cells=$pdo->query('SELECT r.pallet_count,c.zone_no,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id='.(int)$matrix['id'].' ORDER BY r.pallet_count,c.zone_no')->fetchAll();
            check(count($cells)===36,'Missing persisted snapshot.');
            foreach($cells as $i=>$cell) check((float)$cell['price']===(float)$rows[$i]['net_price'],'Snapshot price differs.');
            $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch();
            check($set['country_code']==='DE' && $set['pallet_type_code']==='IBC','Selected data changed.');
            check((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_models')->fetchColumn()===1,'Zone model not reused.');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other offer/block changed.');
        }
        $snapshot=static function() use($pdo): array { $out=[];foreach(['freight_tariff_sets','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_cells'] as $table)$out[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();return $out; };
        $before=$snapshot();
        foreach([['matrix_import_price_basis'=>''],['matrix_import_price_basis'=>'bad'],['matrix_import_price_basis'=>[]],['matrix_import_price_basis'=>'VP','excel_matrix_data'=>str_replace('€ 54,97','bad',$post['excel_matrix_data'])]] as $invalid) {
            $r=$request(array_replace($post,$invalid));check(str_contains($r['url'],'excel_import_error='),'Invalid input accepted.');check($snapshot()===$before,'Invalid input wrote data.');
            check($r['draft']['excel_matrix_data']===($invalid['excel_matrix_data']??$post['excel_matrix_data']),'Draft text lost.');
            if (($invalid['matrix_import_price_basis']??null)==='VP')check($r['draft']['matrix_import_price_basis']==='VP','Selected basis lost after error.');
        }
        $legacy=$request(array_replace($post,['excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_europallet.tsv')]));
        check(str_contains($legacy['url'],'excel_imported=1'),'Already open legacy form broken.');
        $parcelPost=array_replace($post,['excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_parcel_weight.tsv'),'matrix_import_price_basis'=>'PP']);
        foreach([1,2] as $repeat){
            $result=$request($parcelPost);
            check(str_contains($result['url'],'excel_imported=1')&&$result['draft']===null,'Parcel offer import failed: '.$result['url']);
            $rows=$pdo->query('SELECT l.pallet_count,l.from_text,l.net_price,r.weight_to_kg FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY r.sort_order,z.zone_number')->fetchAll();
            check(count($rows)===35,'Package cells lost in offer.');
            $weights=[3,5,10,15,20,25,31.5];$prices=[10.64,12.45,14.25,16.29,20.06,23.21,26.64];
            foreach($rows as $i=>$row){$tier=intdiv($i,5);check((int)$row['pallet_count']===1&&(float)$row['net_price']===$prices[$tier]&&(float)$row['weight_to_kg']===(float)$weights[$tier],'Package price/weight changed in offer.');check($row['from_text']==='bis '.str_replace('.',',',(string)$weights[$tier]).' kg','Offer tier label lost.');}
            $matrixId=(int)$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            $cells=$pdo->query('SELECT r.row_label,r.pallet_count,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id='.$matrixId.' ORDER BY r.sort_order,c.zone_no')->fetchAll();
            check(count($cells)===35,'Package snapshot lost.');
            foreach($cells as $i=>$cell){check((float)$cell['price']===(float)$rows[$i]['net_price']&&$cell['row_label']===$rows[$i]['from_text'],'Package snapshot price/label/weight lost.');}
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Package import changed other block.');
        }
        $before=$snapshot();
        $r=$request(array_replace($parcelPost,['excel_matrix_data'=>str_replace('12,45 €','missing',$parcelPost['excel_matrix_data'])]));
        check(str_contains($r['url'],'excel_import_error=')&&$snapshot()===$before,'Invalid package import wrote data.');
        check($r['draft']['matrix_import_price_basis']==='PP','Package selection lost in error draft.');
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('EWP','Einwegpalette','EWP',1)");
        $ewpPost=array_replace($post,['excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_ewp_text_zones.tsv'),'matrix_import_price_basis'=>'FP','freight_load_unit_code'=>'EWP']);
        $expectedPrices=[[24.78,33.10,34.74,42.62,45.92,53.83],[27.98,37.38,39.21,48.11,51.82,60.79]];
        $regions=['Graz','Stmk., südl.Bgld.','Wien, nördl.Bgld. Ktn.','Sbg., NÖ, OÖ','Tirol, Osttirol','Vorarlberg'];
        $ewpModel=0;
        foreach([1,2] as $repeat){
            $result=$request($ewpPost);
            check(str_contains($result['url'],'excel_imported=1')&&$result['draft']===null,'EWP offer import failed: '.$result['url']);
            $rows=$pdo->query('SELECT l.pallet_count,l.from_text,l.to_text,l.net_price,r.weight_to_kg FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY r.sort_order,z.zone_number')->fetchAll();
            check(count($rows)===12,'EWP cells lost in offer.');
            foreach($rows as $i=>$row){$tier=intdiv($i,6);$zone=$i%6;
                check((int)$row['pallet_count']===1&&(float)$row['net_price']===$expectedPrices[$tier][$zone]&&(float)$row['weight_to_kg']===[100.0,150.0][$tier],'EWP price/weight changed.');
                check($row['from_text']==='bis '.[100,150][$tier].' kg'&&$row['to_text']===$regions[$zone],'Offer text zone/weight lost.');
            }
            $matrixId=(int)$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            $cells=$pdo->query('SELECT r.row_label,r.pallet_count,c.zone_label,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id='.$matrixId.' ORDER BY r.sort_order,c.zone_no')->fetchAll();
            check(count($cells)===12,'EWP snapshot lost.');
            foreach($cells as $i=>$cell)check((float)$cell['price']===(float)$rows[$i]['net_price']&&$cell['row_label']===$rows[$i]['from_text']&&$cell['zone_label']===$rows[$i]['to_text'],'EWP snapshot price/label/weight lost.');
            $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch();
            check($set['pallet_type_code']==='EWP','Selected load unit lost.');
            if($ewpModel)check((int)$set['zone_model_id']===$ewpModel,'Repeated EWP model duplicated.');
            $ewpModel=(int)$set['zone_model_id'];check($ewpModel>0,'Text model not created.');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'EWP changed other offer/block.');
        }
        $before=$snapshot();$r=$request(array_replace($ewpPost,['matrix_import_price_basis'=>'PP']));
        check(str_contains($r['url'],'excel_import_error=')&&$snapshot()===$before,'Invalid EWP basis wrote data.');
        echo "EWP offer request: all 12 prices, upper weights, text zones, snapshots, repeats and unrelated block isolation passed\n";
        echo "Package offer request: PP, 35 prices/weights, labels, repeat, snapshots, isolation and error draft passed\n";
        echo "Offer import request/storage: FP/VP, 36 prices, repeat, snapshots, selected dimensions, zone reuse, drafts, invalid input and old forms passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
