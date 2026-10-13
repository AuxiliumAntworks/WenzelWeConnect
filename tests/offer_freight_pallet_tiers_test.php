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
        $pdo->exec("INSERT INTO freight_pallet_types VALUES('IBC','IBC Container','IBC',1),('EUP','Europalette','EUP',1)");
        $pdo->exec('CREATE TABLE freight_zone_models (id INT AUTO_INCREMENT PRIMARY KEY,country_code CHAR(2),name VARCHAR(180),sender_location_label VARCHAR(180),description TEXT,is_active INT,sort_order INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_zones (id INT AUTO_INCREMENT PRIMARY KEY,zone_model_id INT,zone_number INT,zone_name VARCHAR(120),description TEXT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (id INT AUTO_INCREMENT PRIMARY KEY,zone_id INT,plz_from VARCHAR(12),plz_to VARCHAR(12),label VARCHAR(120),sort_order INT,created_at DATETIME,updated_at DATETIME)');
        $pdo->exec("INSERT INTO offer_freight_tariff_lines(offer_id,block_instance_id,net_price,created_at,updated_at) VALUES(2,22,777,NOW(),NOW()),(1,22,888,NOW(),NOW())");
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        $untouched=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll();
        $post=['action'=>'import_offer_excel_matrix','excel_matrix_data'=>file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'),'freight_type'=>'piece_goods','freight_sender_country'=>'DE','freight_sender_zip'=>'10115','freight_sender_city'=>'Synthetischer Ort','freight_load_unit_code'=>'IBC','freight_weight_from'=>'0','freight_weight_to'=>'900','freight_length_cm'=>'120','freight_width_cm'=>'100','freight_height_cm'=>'140','freight_stackable'=>'nein'];
        $request=static function(array $post, bool $expectError = false) use($database): array {
            $process=proc_open([PHP_BINARY,__FILE__,'request'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            fwrite($pipes[0],json_encode(['database'=>$database,'post'=>$post,'expect_error'=>$expectError],JSON_THROW_ON_ERROR));fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            check(proc_close($process)===0 && ($err==='' || str_contains($err,'synthetic snapshot failure')), 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };

        require __DIR__.'/freight_matrix_pallet_tiers_test.php';
        $source=tierInput();$labels=tierLabels();$regions=array_values(tierRegions());
        $post=array_replace($post,['excel_matrix_data'=>$source,'matrix_import_price_basis'=>'VP','freight_load_unit_code'=>'EUP','freight_sender_country'=>'AT']);
        for($repeat=0;$repeat<2;$repeat++){
            $result=$request($post);check(str_contains($result['url'],'excel_imported=1'),'Import failed: '.$result['url']);
            $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch();$setId=(int)$set['id'];
            $rows=$pdo->query('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id='.$setId.' ORDER BY sort_order,id')->fetchAll();
            $cols=$pdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id='.$setId.' ORDER BY sort_order,id')->fetchAll();
            check(array_column($rows,'row_label')===$labels&&array_column($cols,'zone_name')===$regions,'Labels/columns lost.');
            $lines=$pdo->query('SELECT l.*,r.sort_order AS row_sort FROM offer_freight_tariff_lines l JOIN freight_tariff_price_rows r ON r.id=l.price_row_id JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL ORDER BY r.sort_order,z.zone_number')->fetchAll();
            check(count($lines)===54,'Offer cells missing.');
            foreach($lines as $i=>$line){$tier=intdiv($i,6);$zone=$i%6;
                check((float)$line['net_price']===tierPrices()[$tier][$zone]&&(float)$line['net_total']===tierPrices()[$tier][$zone],'Offer total changed.');
                check($line['from_text']===$labels[$tier]&&(int)$line['pallet_count']===[1,3,5,10,15,20,25,30,0][$tier],'Offer tier/full load changed.');
            }
            $matrixId=(int)$pdo->query('SELECT id FROM offer_freight_matrices ORDER BY id DESC LIMIT 1')->fetchColumn();
            $cells=$pdo->query('SELECT r.row_label,r.pallet_count,c.price,c.zone_label FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id='.$matrixId.' ORDER BY r.sort_order,c.zone_no')->fetchAll();
            check(count($cells)===54,'Snapshot cells missing.');
            foreach($cells as $i=>$cell) check($cell['row_label']===$lines[$i]['from_text']&&(float)$cell['price']===(float)$lines[$i]['net_price']&&$cell['zone_label']===$regions[$i%6],'Snapshot changed.');
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Changed another offer/block.');
            $prepared=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId),null,[],1);
            $group=array_values($prepared['groups'])[0];
            check(array_column($group['rows'],'label')===$labels,'PDF tier labels/order changed: '.json_encode(array_column($group['rows'],'label')));
            $html=App\Views\OfferFreightPdfRenderer::html($prepared);
            foreach($labels as $label)check(str_contains($html,$label),'PDF label missing.');
            if($out=getenv('PALLET_TIER_OUTPUT')){
                file_put_contents($out.'/prepared.json',json_encode($prepared,JSON_THROW_ON_ERROR));
                file_put_contents($out.'/view.json',json_encode(['set'=>$set,'rows'=>$rows,'zones'=>$cols,'lines'=>$lines],JSON_THROW_ON_ERROR));
            }
        }
        $snapshot=static function()use($pdo):array{$out=[];foreach(['freight_tariff_sets','freight_tariff_zones','freight_tariff_price_rows','freight_tariff_prices','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells']as$t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;};
        $before=$snapshot();
        foreach(['FP','PP'] as $basis){$result=$request(array_replace($post,['matrix_import_price_basis'=>$basis]));check(str_contains($result['url'],'excel_import_error=')&&$snapshot()===$before,'Invalid basis mutated data.');}
        $pdo->exec("CREATE TRIGGER tier_snapshot_fail BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $result=$request($post);check(str_contains($result['url'],'excel_import_error=')&&$snapshot()===$before,'Partial snapshot commit.');$pdo->exec('DROP TRIGGER tier_snapshot_fail');
        // The offer-owned upper/from switches persist through separate real requests.
        $switchRow=(int)$lines[0]['price_row_id'];
        $quantitiesAndPrices=$pdo->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
        foreach([['0','1','bis 1 Pal.'],['1','0','ab 1 Pal.'],['0','0','1 Pal.']] as [$from,$until,$expected]) {
            $request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_row_from'=>[$switchRow=>$from],'offer_row_until'=>[$switchRow=>$until]]);
            check($pdo->query('SELECT DISTINCT from_text FROM offer_freight_tariff_lines WHERE price_row_id='.$switchRow)->fetchAll(PDO::FETCH_COLUMN)===[$expected],'Checkbox state did not persist.');
            $pdf=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId),null,[],1);
            check(str_contains(App\Views\OfferFreightPdfRenderer::html($pdf),$expected),'Reloaded PDF lost prefix.');
            check($pdo->query('SELECT id,pallet_count,net_price,quantity,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll()===$quantitiesAndPrices,'Checkbox recalculated quantities/prices.');
        }
        $before=$snapshot();
        $pdo->exec("CREATE TRIGGER until_edit_fail BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $failed=$request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_row_from'=>[$switchRow=>'0'],'offer_row_until'=>[$switchRow=>'1']],true);
        check(str_contains($failed['error']??'','nicht vollständig gespeichert')&&$snapshot()===$before,'Checkbox/snapshot were partially committed.');
        $pdo->exec('DROP TRIGGER until_edit_fail');
        $first=$lines[6]; // bis 3 Pal.
        $before=$snapshot();
        $pdo->exec("CREATE TRIGGER tier_edit_fail BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $failed=$request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>[$first['id']=>'1000,00']],true);
        check(str_contains($failed['error'] ?? '', 'nicht vollständig gespeichert'), 'Expected snapshot error missing.');
        check($snapshot()===$before,'Partial price-edit/snapshot commit.');$pdo->exec('DROP TRIGGER tier_edit_fail');
        $result=$request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>[$first['id']=>'499,25',$untouched[0]['id']=>'1,00'],'offer_row_from'=>[$first['price_row_id']=>'1',$lines[48]['price_row_id']=>'1']]);
        check(str_contains($result['url'],'customer_matrix_saved'),'Price save failed.');
        check((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.(int)$first['id'])->fetchColumn()===499.25,'Edited price lost.');
        check($pdo->query('SELECT from_text FROM offer_freight_tariff_lines WHERE id='.(int)$first['id'])->fetchColumn()==='bis 3 Pal.','Upper limit turned into lower limit.');
        check($pdo->query('SELECT from_text FROM offer_freight_tariff_lines WHERE id='.(int)$lines[48]['id'])->fetchColumn()==='Komplettladung','Full load turned into quantity.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Price edit escaped block.');
        $expectedLines=$pdo->query('SELECT id,from_text,pallet_count,net_price FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id')->fetchAll();
        foreach(['renumber_offer_matrix_rows','convert_offer_matrix_prices','sort_offer_matrix_rows_by_label'] as $action){
            $request(['action'=>$action,'tariff_set_id'=>$setId]);
            check(array_slice($pdo->query('SELECT id,from_text,pallet_count,net_price FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id')->fetchAll(),6)===array_slice($expectedLines,6),'Utility changed upper limits or totals: '.$action);
        }
        $copy=(new App\Services\FreightMatrixImportService())->copyTariffMatrix($pdo,$setId,[]);
        foreach([false,true] as $replace){$result=(new App\Services\FreightMatrixImportService())->import($pdo,$copy,$source,$replace,true,'Synthetic origin','VP');check($result['rows']===9&&$result['prices']===54,'Repeat/update/replace differs.');}
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_prices WHERE tariff_set_id='.$copy)->fetchColumn()===54,'Copy cells differ.');
        echo "Pallet tier offer storage: 54 totals, snapshots/PDF, repeat/copy, edit/reload, tier preservation, block isolation and rollback passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
