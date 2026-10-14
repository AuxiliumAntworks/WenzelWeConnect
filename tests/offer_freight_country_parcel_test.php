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
            check(proc_close($process)===0 && ($err==='' || str_contains($err,'synthetic snapshot failure')), 'Request failed: '.$err.' '.$out);
            return json_decode($out,true,512,JSON_THROW_ON_ERROR);
        };

        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/405_parcel_country_matrix_layout.sql')) as $sql) $pdo->exec($sql);
        // Production-shaped service catalog, no operational data.
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/041_central_service_options.sql')) as $sql) {
            if (str_contains($sql,'CREATE TABLE IF NOT EXISTS offer_service_options')) $pdo->exec($sql);
        }
        $pdo->exec('ALTER TABLE offer_service_options ADD service_type VARCHAR(80),ADD sector_codes_json TEXT,ADD category_code VARCHAR(80),ADD category_codes_json TEXT');
        for($i=0;$i<2;$i++) foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/406_parcel_island_surcharge.sql')) as $sql) $pdo->exec($sql);
        $services=$pdo->query("SELECT * FROM offer_service_options WHERE title='Inselzuschlag'")->fetchAll();
        check(count($services)===1&&$services[0]['price_mode']==='on_request'&&$services[0]['price_value']===null,'Island service duplicated or priced.');
        check(json_decode($services[0]['countries_json'],true)===['DE','DK','EE','FI','FR','HR','NL','SE','NO'],'Wrong island countries.');
        $source=file_get_contents(__DIR__.'/fixtures/freight_matrix_country_parcel.tsv');
        $post=array_replace($post,['excel_matrix_data'=>$source,'matrix_import_price_basis'=>'PP']);
        $expected=App\Services\FreightMatrixImportSelection::validate($source,'PP');
        for($repeat=0;$repeat<2;$repeat++) {
            $result=$request($post);
            check(str_contains($result['url'],'excel_imported=1'),'Country import failed: '.$result['url']);
            $set=$pdo->query('SELECT * FROM freight_tariff_sets ORDER BY id DESC LIMIT 1')->fetch();$setId=(int)$set['id'];
            check($set['tariff_basis']==='PARCEL_COUNTRIES'&&$set['zone_model_id']===null,'Country type lost or fake zone model.');
            check((int)$pdo->query('SELECT COUNT(*) FROM freight_zone_models')->fetchColumn()===0,'Country matrix created geographic zones.');
            check(count(App\Services\OfferLogisticsContextService::filterFreightSetsByDestinationCountry([$set],'FR'))===1,'Destination filter lost country matrix.');
            check(App\Services\OfferLogisticsContextService::filterFreightSetsByDestinationCountry([$set],'US')===[],'Unexpected destination admitted.');
            $matrix=$pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id DESC LIMIT 1')->fetch();$matrixId=(int)$matrix['id'];
            check($matrix['parcel_country_layout']===$set['parcel_country_layout'],'Snapshot metadata missing.');
            $countries=$pdo->query('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id='.$setId.' ORDER BY sort_order,id')->fetchAll();
            check(count($countries)===34,'Country count differs.');
            $cellRead=$pdo->prepare('SELECT c.zone_no,c.price FROM offer_freight_matrix_cells c JOIN offer_freight_matrix_rows r ON r.id=c.offer_matrix_row_id WHERE c.offer_matrix_id=? AND r.source_price_row_id=? ORDER BY c.zone_no');
            $lineRead=$pdo->prepare('SELECT z.zone_number,l.net_price FROM offer_freight_tariff_lines l JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=1 AND l.block_instance_id IS NULL AND l.price_row_id=? ORDER BY z.zone_number');
            foreach($countries as $i=>$country) {
                check($country['row_label']===$expected['rows'][$i]['label'],'Wrong country order/marker.');
                $cellRead->execute([$matrixId,$country['id']]);$cells=array_column($cellRead->fetchAll(),'price','zone_no');
                $lineRead->execute([$country['id']]);$prices=array_column($lineRead->fetchAll(),'net_price','zone_number');
                foreach($expected['rows'][$i]['prices'] as $column=>$price) {
                    check($price===null ? !isset($cells[$column])&&!isset($prices[$column]) : isset($cells[$column],$prices[$column])&&(float)$cells[$column]===(float)$price&&(float)$prices[$column]===(float)$price,'Wrong price/unavailable value for '.$country['row_label'].' column '.$column);
                }
            }
            check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other block/offer changed.');
            $pdfRows=App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId);
            $prepared=App\Services\OfferFreightPdfDataService::prepare($pdfRows,null,[],1);
            $group=array_values($prepared['groups'])[0];
            check($group['first_column_label']==='Land'&&count($group['zones'])===8&&count($group['rows'])===34,'PDF dimensions/heading incorrect.');
            $html=App\Views\OfferFreightPdfRenderer::html($prepared);
            check(str_contains($html,'Rückholer')&&str_contains($html,'Deutschland**')&&str_contains($html,'Inselzuschlag (PLZ-Liste auf Anfrage)')&&str_contains($html,'Zone bis<br>'),'PDF metadata lost.');
            file_put_contents('/private/tmp/parcel-country-render.html',$html);
            file_put_contents('/private/tmp/parcel-country-prepared.json',json_encode($prepared,JSON_THROW_ON_ERROR));
            file_put_contents('/private/tmp/parcel-country-view.json',json_encode(['set'=>$set,'rows'=>$countries,'zones'=>$pdo->query('SELECT * FROM freight_tariff_zones WHERE tariff_set_id='.$setId.' ORDER BY zone_number')->fetchAll(),'lines'=>$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id')->fetchAll()],JSON_THROW_ON_ERROR));
        }
        $snapshot=static function()use($pdo):array{$out=[];foreach(['freight_tariff_sets','freight_tariff_zones','freight_tariff_price_rows','freight_tariff_prices','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $t)$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();return $out;};
        $before=$snapshot();
        foreach(['renumber_offer_matrix_rows','convert_offer_matrix_prices','add_offer_matrix_row'] as $action) {
            $result=$request(['action'=>$action,'tariff_set_id'=>$setId]);
            check(str_contains($result['url'],'parcel_matrix_error=quantity')&&$snapshot()===$before,'Country quantity action changed data.');
        }
        $priceLine=$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=1 AND block_instance_id IS NULL ORDER BY id LIMIT 1')->fetch();
        $forged=$request(['action'=>'save_offer_matrix','tariff_set_id'=>0,'offer_line_price'=>[$priceLine['id']=>'-']]);
        check(str_contains($forged['url'],'parcel_matrix_error=quantity')&&$snapshot()===$before,'Omitted set bypassed country validation.');
        foreach(['-','','abc'] as $bad) {
            $result=$request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>[$priceLine['id']=>$bad]]);
            check(str_contains($result['url'],'parcel_matrix_error=price')&&$snapshot()===$before,'Invalid price became zero.');
        }
        $result=$request(['action'=>'save_offer_matrix','tariff_set_id'=>$setId,'offer_line_price'=>[$priceLine['id']=>'9,25',$untouched[0]['id']=>'1,00',$untouched[1]['id']=>'1,00'],'offer_row_from'=>[$priceLine['price_row_id']=>'1']]);
        check(str_contains($result['url'],'customer_matrix_saved'),'Price save failed.');
        check((float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id='.(int)$priceLine['id'])->fetchColumn()===9.25,'Price edit lost.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Price save changed other block/offer.');
        check($pdo->query('SELECT from_text FROM offer_freight_tariff_lines WHERE id='.(int)$priceLine['id'])->fetchColumn()==='Österreich','Quantity prefix applied to country.');
        $before=$snapshot();
        $pdo->exec("CREATE TRIGGER country_snapshot_fail BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot failure'");
        $result=$request($post);
        check(str_contains($result['url'],'excel_import_error=')&&$snapshot()===$before,'Snapshot failure partially committed import.');
        $pdo->exec('DROP TRIGGER country_snapshot_fail');
        // Updating a source cell to unavailable removes it; zero remains a real price.
        $newSource=str_replace('8,25','0,00',$source);
        $newSource=str_replace('82,50','-',$newSource);
        (new App\Services\FreightMatrixImportService())->import($pdo,$setId,$newSource,false,true,'','PP');
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_prices WHERE tariff_set_id='.$setId)->fetchColumn()===261,'Unavailable update did not remove prices.');
        check((float)$pdo->query('SELECT net_price FROM freight_tariff_prices WHERE tariff_set_id='.$setId.' ORDER BY price_row_id,zone_id LIMIT 1')->fetchColumn()===0.0,'Zero price lost.');
        // Even with no return service anywhere, the dedicated return column survives.
        $allLines=explode("\n",trim($source,"\r\n"));
        foreach($allLines as $i=>&$text)if($i>1){$parts=explode("\t",$text);$parts[count($parts)-1]='-';$text=implode("\t",$parts);}unset($text);
        $result=$request(array_replace($post,['excel_matrix_data'=>implode("\n",$allLines)]));
        check(str_contains($result['url'],'excel_imported=1'),'No-return matrix rejected.');
        $lastSet=(int)$pdo->query('SELECT MAX(id) FROM freight_tariff_sets')->fetchColumn();
        $noReturn=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$lastSet),null,[],1);
        check(count(array_values($noReturn['groups'])[0]['zones'])===8,'Empty return column lost in PDF.');
        $copy=(new App\Services\FreightMatrixImportService())->copyTariffMatrix($pdo,$lastSet,[]);
        $copied=$pdo->query('SELECT * FROM freight_tariff_sets WHERE id='.$copy)->fetch();
        check($copied['tariff_basis']==='PARCEL_COUNTRIES','Copied source type lost.');
        $copiedLayout=json_decode($copied['parcel_country_layout'],true,512,JSON_THROW_ON_ERROR);
        $copiedRowIds=$pdo->query('SELECT id FROM freight_tariff_price_rows WHERE tariff_set_id='.$copy.' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        check(array_map('intval',array_keys($copiedLayout['row_countries']))===array_map('intval',$copiedRowIds),'Copied country row references not remapped.');
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_prices WHERE tariff_set_id='.$copy)->fetchColumn()===238,'Copied unavailable prices changed.');
        // Another source chooses its own countries, order and island markers.
        $header=implode("\n",array_slice(explode("\n",rtrim($source)),0,2))."\n";
        $values="\t1,25\t2,50\t3,75\t4,00\t5,25\t6,50\t7,75\t-\n";
        $variableSource=$header.'Japan**'.$values.'Kanada'.$values.'Neuseeland**'.$values."** > Inselzuschlag (PLZ-Liste auf Anfrage)";
        $result=$request(array_replace($post,['excel_matrix_data'=>$variableSource]));
        check(str_contains($result['url'],'excel_imported=1'),'Variable countries rejected by offer save.');
        $variableSet=(int)$pdo->query('SELECT MAX(id) FROM freight_tariff_sets')->fetchColumn();
        $variableRows=$pdo->query('SELECT row_label,info_text FROM freight_tariff_price_rows WHERE tariff_set_id='.$variableSet.' ORDER BY sort_order,id')->fetchAll();
        check(array_column($variableRows,'row_label')===['Japan**','Kanada','Neuseeland**'],'Country selection/order lost on save.');
        check($variableRows[0]['info_text']==='** Inselzuschlag (PLZ-Liste auf Anfrage)'&&$variableRows[1]['info_text']==='','Postcode-list note lost on save.');
        $variablePdf=App\Services\OfferFreightPdfDataService::prepare(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$variableSet),null,[],1);
        $variableHtml=App\Views\OfferFreightPdfRenderer::html($variablePdf);
        check(str_contains($variableHtml,'Japan**')&&str_contains($variableHtml,'Neuseeland**')&&!str_contains($variableHtml,'Österreich'),'PDF used original country list.');
        // Updating an existing country via ISO alias does not add another row.
        (new App\Services\FreightMatrixImportService())->import($pdo,$variableSet,$header.'JP'.$values,false,true,'','PP');
        check((int)$pdo->query('SELECT COUNT(*) FROM freight_tariff_price_rows WHERE tariff_set_id='.$variableSet)->fetchColumn()===3,'Country alias duplicated stored row.');
        check($pdo->query('SELECT info_text FROM freight_tariff_price_rows WHERE tariff_set_id='.$variableSet.' ORDER BY sort_order,id LIMIT 1')->fetchColumn()==='','Removed island marker remained in stored row.');
        $variableCopy=(new App\Services\FreightMatrixImportService())->copyTariffMatrix($pdo,$variableSet,[]);
        $copyLabels=$pdo->query('SELECT row_label FROM freight_tariff_price_rows WHERE tariff_set_id='.$variableCopy.' ORDER BY sort_order,id')->fetchAll(PDO::FETCH_COLUMN);
        check($copyLabels===['Japan','Kanada','Neuseeland**'],'Variable country copy lost rows or markings.');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Variable import changed another block/offer.');
        echo "Variable countries: offer save/reload, alias update, source markers, PDF and copy passed\n";
        echo "Country parcel storage: 34 countries/263 exact prices, unavailable, snapshots, repeated import, rollback, country filters, edits, block isolation and on-request migration passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
