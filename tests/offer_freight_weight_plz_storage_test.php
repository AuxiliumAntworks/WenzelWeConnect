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
    $runtime=getenv('WC_WEIGHT_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
    check((bool)preg_match('~^/private/tmp/weconnect-mariadb-'.posix_geteuid().'-(?:matrix-block|weight-plz)$~D',$runtime),'Unexpected local instance path.');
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

        $pasted = ($argv[1] ?? 'plz') === 'plz';
        require __DIR__.($pasted ? '/freight_matrix_weight_plz_test.php' : '/freight_matrix_weight_import_test.php');
        $fixture = $pasted ? 'freight_matrix_weight_plz.tsv' : 'freight_matrix_weight.tsv';
        $expectedWeights = $pasted ? pastedWeightLimits() : weightLimits();
        $expectedPrices = $pasted ? pastedWeightPrices() : weightPrices();
        $expectedRows = count($expectedWeights);
        $expectedCells = $expectedRows * 5;
        $invalidPrice = $pasted ? '26,92' : '34,85';
        $weightPost=array_replace($post,['excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/'.$fixture),'matrix_import_price_basis'=>'GW','freight_weight_to'=>(string)max($expectedWeights)]);
        foreach([1,2] as $repeat){
            $result=$request($weightPost);
            check(str_contains($result['url'],'excel_imported=1')&&$result['draft']===null,'Weight offer import failed: '.$result['url']);
            $rows=$pdo->query('SELECT l.pallet_count,l.from_text,l.net_price,r.weight_to_kg,z.zone_number FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY r.sort_order,z.zone_number')->fetchAll();
            check(count($rows)===$expectedCells,'Weight cells lost in offer.');
            foreach($rows as $i=>$row){$tier=intdiv($i,5);check((int)$row['pallet_count']===1&&(float)$row['net_price']===$expectedPrices[$tier][(int)$row['zone_number']-1]&&(float)$row['weight_to_kg']===(float)$expectedWeights[$tier],'Shipment total/weight changed in offer.');check($row['from_text']==='bis '.(string)$expectedWeights[$tier].' kg','Offer tier label lost: '.$row['from_text']);}
            $matrixId=(int)$pdo->query('SELECT id FROM offer_freight_matrices WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
            $cells=$pdo->query('SELECT r.row_label,r.pallet_count,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id='.$matrixId.' ORDER BY r.sort_order,c.zone_no')->fetchAll();
            check(count($cells)===$expectedCells,'Weight snapshot lost.');
            foreach($cells as $i=>$cell){check((float)$cell['price']===(float)$rows[$i]['net_price']&&$cell['row_label']===$rows[$i]['from_text'],'Weight snapshot price/label lost.');}
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Weight import changed other block.');
            /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – kein zentrales Zonenmodell */ check((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_models')->fetchColumn()===0,'Zoning duplicated.');
            $validation=App\Services\FreightMatrixImportSelection::validate($weightPost['excel_matrix_data'],'GW');
            $validation['country_code']='DE';
            $postalPayload=App\Services\ZoneModelService::payloadFromValidation($validation,'Synthetic origin');
            $expectedPostal=[];
            foreach($postalPayload['zones'] as $zone=>$definition)foreach($definition['ranges'] as $range){
                $expectedPostal[]=[(int)$zone,$range['from'],$range['to']];
            }
            /* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot – PLZ an der eigenen Matrix */ $storedPostal=$pdo->query('SELECT z.zone_number,r.plz_from,r.plz_to FROM freight_tariff_zone_plz_ranges r JOIN freight_tariff_zones z ON z.id=r.zone_id JOIN offer_freight_matrices m ON m.source_tariff_set_id=z.tariff_set_id WHERE m.id='.$matrixId.' ORDER BY z.zone_number,r.sort_order,r.id')->fetchAll();
            check(array_map(static fn($row)=>[(int)$row['zone_number'],$row['plz_from'],$row['plz_to']],$storedPostal)===$expectedPostal,'Stored PLZ ranges changed.');

        }
        $snapshot=static function() use($pdo): array { $out=[];foreach(['freight_tariff_sets','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_cells','freight_tariff_prices'] as $table)$out[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();return $out; };
        $before=$snapshot();
        foreach(['', 'GW', 'bad'] as $basis){
            $r=$request(array_replace($weightPost,['matrix_import_price_basis'=>$basis,'excel_matrix_data'=>str_replace($invalidPrice,'missing',$weightPost['excel_matrix_data'])]));
            check(str_contains($r['url'],'excel_import_error=')&&$snapshot()===$before,'Invalid weight import wrote data.');
            check($r['draft']['matrix_import_price_basis']===$basis,'Selection lost in error draft.');
        }
        $setId=(int)$pdo->query('SELECT id FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetchColumn();
        $service=new App\Services\FreightMatrixImportService();
        foreach([false,true,false] as $replace){
            $saved=$service->import($pdo,$setId,$weightPost['excel_matrix_data'],$replace,true,'DE 10115 Synthetischer Ort','GW');
            check($saved['rows']===$expectedRows&&$saved['prices']===$expectedCells&&$saved['zone_model_action']==='none'/* Nutzerauftrag 23.11.2026: Frachtmatrix nur im Angebot */,'Central import/repeat differs.');
            $central=$pdo->query('SELECT r.weight_to_kg,z.zone_number,p.net_price FROM freight_tariff_prices p JOIN freight_tariff_price_rows r ON r.id=p.price_row_id JOIN freight_tariff_zones z ON z.id=p.zone_id WHERE p.tariff_set_id='.$setId.' ORDER BY r.sort_order,z.zone_number')->fetchAll();
            check(count($central)===$expectedCells,'Central import duplicated weights.');
            foreach($central as $i=>$cell)check((float)$cell['net_price']===$expectedPrices[intdiv($i,5)][(int)$cell['zone_number']-1]&&(float)$cell['weight_to_kg']===(float)$expectedWeights[intdiv($i,5)],'Central total or weight differs.');
            $before=$snapshot();
            try{$service->import($pdo,$setId,str_replace($invalidPrice,'missing',$weightPost['excel_matrix_data']),$replace,true,'DE 10115 Synthetischer Ort','GW');throw new LogicException('Invalid central import accepted.');}
            catch(RuntimeException $e){check($snapshot()===$before,'Invalid central input changed data.');}
        }
        echo "Weight storage: offer requests, {$expectedCells} totals, snapshots, repeat, neighbor isolation, draft, central update/replace, invalid input passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
