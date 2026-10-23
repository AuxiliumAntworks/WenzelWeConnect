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
    $runtime=getenv('BULKINESS_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.posix_geteuid().'-matrix-block';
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
        session_start(); $_SESSION['user_id']=1; $_POST=$payload['post'];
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
        $pdo->exec('CREATE TABLE offer_block_instances (id INT UNSIGNED PRIMARY KEY,offer_id INT)');
        $pdo->exec('INSERT INTO offer_block_instances VALUES(22,2)');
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
        $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/408_offer_freight_bulkiness.sql');
        for($repeat=0;$repeat<2;$repeat++)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
        $result=$request($post+['matrix_import_price_basis'=>'FP']);check(str_contains($result['url'],'excel_imported=1'),'Fixture import failed');
        $matrix=$pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id DESC LIMIT 1')->fetch();$setId=(int)$matrix['source_tariff_set_id'];
        $setPost=['action'=>'save_offer_matrix','tariff_set_id'=>(string)$setId,'bulkiness_present'=>'1','bulkiness_revision'=>App\Services\OfferFreightBulkinessService::revision($matrix),'bulkiness_rows'=>[['kg'=>'1750','unit'=>'ldm'],['kg'=>'333,5','unit'=>'cbm']]];
        $result=$request($setPost);check(str_contains($result['url'],'customer_matrix_saved=1'),'Matrix save failed');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        check(App\Services\OfferFreightBulkinessService::lines($saved['bulkiness_rules_json'])===['1.750 kg je ldm','333,5 kg je cbm'],'Saved values lost');
        check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===1,'Atomic audit missing');
        $snapshot=static function()use($pdo):array{$all=[];foreach(['offer_freight_matrices','offer_freight_matrix_cells','offer_freight_tariff_lines','audit_logs'] as $table)$all[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();return $all;};
        $before=$snapshot();
        $bad=$setPost;$bad['offer_line_price']=[(string)$pdo->query('SELECT id FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL LIMIT 1')->fetchColumn()=>'999'];
        $result=$request($bad);check(str_ends_with($result['url'],'#freight-bulkiness')&&$snapshot()===$before,'Stale form overwrote price or rules');
        check($result['bulk']['post']['offer_line_price']===$bad['offer_line_price'],'Conflict discarded price draft');
        $bad['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);$bad['bulkiness_rows'][0]['kg']='-1';
        $result=$request($bad);check(str_ends_with($result['url'],'#freight-bulkiness')&&$snapshot()===$before,'Invalid rules changed matrix');
        $old=['action'=>'save_offer_matrix','tariff_set_id'=>(string)$setId];$request($old);
        check($pdo->query('SELECT bulkiness_rules_json FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetchColumn()===$saved['bulkiness_rules_json'],'Old form erased rows');
        $pdfRows=App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,0,$setId);
        $groups=App\Services\OfferFreightPdfDataService::matrixGroups($pdfRows,0);
        check(count($groups)===1&&reset($groups)['bulkiness_rules_json']===$saved['bulkiness_rules_json'],'PDF data lost saved rules');
        // Production-shaped legacy fallback: metadata/rows exist but no snapshot cells.
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM offer_freight_matrix_cells WHERE offer_matrix_id='.(int)$matrix['id']);
            $pdo->exec('UPDATE offer_freight_matrices SET block_instance_id=11 WHERE id='.(int)$matrix['id']);
            $legacyRows=$pdfRows;
            foreach($legacyRows as &$line){$line['block_instance_id']=11;unset($line['bulkiness_rules_json']);}unset($line);
            check(App\Services\OfferFreightPdfDataService::customerMatrixRows($pdo,1,11,$setId)===[], 'Fallback fixture still has cells');
            $resolved=App\Services\OfferFreightPdfDataService::rowsForBlock($legacyRows,['id'=>11],['tariff_set_id'=>$setId],1);
            check(array_column($resolved,'net_price')===array_column($legacyRows,'net_price'),'Fallback changed saved prices');
            check(array_unique(array_column($resolved,'bulkiness_rules_json'))===[$saved['bulkiness_rules_json']],'Fallback lost rules');
            $html=App\Views\OfferFreightPdfRenderer::html(App\Services\OfferFreightPdfDataService::prepare($resolved,11));
            check(strpos($html,'Sperrigkeit')>strpos($html,'</table>')&&str_contains($html,'1.750 kg je ldm')&&str_contains($html,'333,5 kg je cbm'),'Fallback PDF HTML missing notes below matrix');
            if ($qaDir=getenv('BULKINESS_FALLBACK_QA_DIR')) {
                if(!is_dir($qaDir))mkdir($qaDir,0700,true);
                file_put_contents($qaDir.'/fallback.html',$html);
            }
            $otherSet=$legacyRows;foreach($otherSet as &$line)$line['tariff_set_id']=$setId+1000;unset($line);
            $otherSet=App\Services\OfferFreightPdfDataService::applyOfferMatrixRowLabels($pdo,1,11,$setId,$otherSet);
            check(!array_filter($otherSet,static fn($line)=>!empty($line['bulkiness_rules_json'])),'Notes leaked to another tariff matrix');
            // Notes must survive even when no row labels are available.
            $pdo->exec('DELETE FROM offer_freight_matrix_rows WHERE offer_matrix_id='.(int)$matrix['id']);
            $resolved=App\Services\OfferFreightPdfDataService::rowsForBlock($legacyRows,['id'=>11],['tariff_set_id'=>$setId],1);
            check(array_unique(array_column($resolved,'bulkiness_rules_json'))===[$saved['bulkiness_rules_json']],'Empty labels discarded notes');
            $neighbor=App\Services\OfferFreightPdfDataService::rowsForBlock($legacyRows,['id'=>22],['tariff_set_id'=>$setId],2);
            check(!array_filter($neighbor,static fn($line)=>!empty($line['bulkiness_rules_json'])),'Notes leaked to another offer');
        } finally { $pdo->rollBack(); }
        $_SESSION=['user_id'=>2];
        $next=array_replace($setPost,['bulkiness_revision'=>App\Services\OfferFreightBulkinessService::revision($saved),'bulkiness_rows'=>[['kg'=>'2000','unit'=>'ldm']]]);
        $pdo->beginTransaction();App\Services\OfferFreightBulkinessService::save($pdo,1,0,$setId,$next,2);$pdo->commit();
        check((int)$pdo->query('SELECT user_id FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn()===2,'Normal permitted actor rejected');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();$next['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);
        foreach([3,2,1] as $actor){
            if($actor===2)$pdo->exec('DELETE FROM role_permissions WHERE role_id=2');
            if($actor===1)$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
            $_SESSION=['user_id'=>$actor];$before=$snapshot();$pdo->beginTransaction();
            try{App\Services\OfferFreightBulkinessService::save($pdo,1,0,$setId,$next,$actor);throw new LogicException('Blocked/revoked actor accepted');}catch(DomainException){}finally{$pdo->rollBack();}
            check($snapshot()===$before,'Denied actor changed data');
        }
        $pdo->exec('INSERT INTO user_roles VALUES(1,1)');$_SESSION=['user_id'=>1];
        foreach([[1,22,$setId],[2,0,$setId]] as [$offer,$block,$set]){
            $pdo->beginTransaction();try{App\Services\OfferFreightBulkinessService::save($pdo,$offer,$block,$set,$next,1);throw new LogicException('Wrong owner accepted');}catch(DomainException){}finally{$pdo->rollBack();}
        }
        $before=$snapshot();$pdo->exec("CREATE TRIGGER reject_bulk_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit rejection'");
        $next['bulkiness_rows']=[];$pdo->beginTransaction();
        try{App\Services\OfferFreightBulkinessService::save($pdo,1,0,$setId,$next,1);throw new LogicException('Audit failure ignored');}catch(PDOException){}finally{$pdo->rollBack();}
        check($snapshot()===$before,'Audit failure left partial write');$pdo->exec('DROP TRIGGER reject_bulk_audit');
        $before=$snapshot();$pdo->exec("CREATE TRIGGER reject_bulk_snapshot BEFORE INSERT ON offer_freight_matrix_cells FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic snapshot rejection'");
        try{$request($next);throw new LogicException('Snapshot failure ignored');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Request failed'),'Unexpected snapshot error');}
        check($snapshot()===$before,'Snapshot failure left partial rules/audit');$pdo->exec('DROP TRIGGER reject_bulk_snapshot');
        $result=$request($next);check(str_contains($result['url'],'customer_matrix_saved=1'),'Remove all failed');
        check($pdo->query('SELECT bulkiness_rules_json FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetchColumn()==='[]','Remove all not persisted');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Neighbor data changed');
        // Global custom units pass through the real matrix request and remain offer-owned.
        $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,setting_type VARCHAR(20),label VARCHAR(190),description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)');
        $catalog=App\Services\FreightBulkinessUnitCatalog::class;
        $catalog::save($pdo,1,null,'','Palette',$catalog::revision($catalog::current($pdo)));
        $units=$catalog::current($pdo);$customId=array_key_last($units);
        $matrix=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        $customPost=array_replace($setPost,['bulkiness_revision'=>App\Services\OfferFreightBulkinessService::revision($matrix),'bulkiness_rows'=>[['kg'=>'250,5','unit'=>'Palette']]]);
        $result=$request($customPost);check(str_contains($result['url'],'customer_matrix_saved=1'),'Custom unit request failed');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        $catalog::save($pdo,1,null,$customId,'Europalette',$catalog::revision($units));
        $form=App\Services\OfferFreightBulkinessService::formData($pdo,1,0,$setId);
        check($form['rows']===[['kg'=>'250.5','unit'=>'Palette']],'Rename changed historical selection/new choices');
        check(App\Services\OfferFreightBulkinessService::lines($saved['bulkiness_rules_json'])===['250,5 kg je Palette'],'Historical PDF wording changed');
        $customPost['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);
        $customPost['bulkiness_rows'][0]['kg']='300';
        $result=$request($customPost);check(str_contains($result['url'],'customer_matrix_saved=1'),'Already open pre-rename form rejected');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        $customPost['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);
        $customPost['bulkiness_rows'][0]['unit']='Europalette';
        $result=$request($customPost);check(str_contains($result['url'],'customer_matrix_saved=1'),'Renamed unit not selectable');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        $customPost['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);
        $customPost['bulkiness_rows'][0]['unit']='Unbekannte Einheit';
        $before=$snapshot();$result=$request($customPost);check(str_ends_with($result['url'],'#freight-bulkiness') && $snapshot()===$before,'Unknown unit accepted or changed matrix');
        // Unchanged historical rows submitted through the new text form retain their JSON.
        $textPost=array_replace($customPost,['bulkiness_revision'=>App\Services\OfferFreightBulkinessService::revision($saved),'bulkiness_rows'=>[['text'=>'300 kg je Europalette']]]);
        $before=$snapshot();$bulkAuditCount=(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_bulkiness_saved'")->fetchColumn();$result=$request($textPost);
        check(!isset($result['bulk']) && $pdo->query('SELECT bulkiness_rules_json FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetchColumn()===$saved['bulkiness_rules_json'],'Unchanged text form rewrote historical data');
        check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_bulkiness_saved'")->fetchColumn()===$bulkAuditCount,'Unchanged rules produced a new audit change');
        $textPost['bulkiness_rows']=[['text'=>'bis 1.750 kg / Stellplatz – nach Vereinbarung'],['text'=>'<b>Text</b> & Zuschlag']];
        $result=$request($textPost);check(!isset($result['bulk']),'Free text save failed');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        check(App\Services\OfferFreightBulkinessService::formData($pdo,1,0,$setId)['rows']===$textPost['bulkiness_rows'],'Free text reload changed content');
        check(App\Services\OfferFreightBulkinessService::lines($saved['bulkiness_rules_json'])===array_column($textPost['bulkiness_rows'],'text'),'Free text PDF suffix added');
        $before=$snapshot();$result=$request($textPost);check(isset($result['bulk']) && $snapshot()===$before,'Stale free-text form overwrote data');
        $textPost['bulkiness_revision']=App\Services\OfferFreightBulkinessService::revision($saved);
        foreach (['',str_repeat('W',501),"bad\ntext",[]] as $badText) {
            $invalid=$textPost;$invalid['bulkiness_rows'][0]['text']=$badText;
            $result=$request($invalid);check(isset($result['bulk']) && $snapshot()===$before,'Invalid free text changed data');
            check($result['bulk']['post']['bulkiness_rows'][0]['text']===$badText,'Rejected input lost');
        }
        $invalid=$textPost;$invalid['bulkiness_rows']=array_fill(0,101,['text'=>'zu viele Zeilen']);
        $result=$request($invalid);check(isset($result['bulk']) && $snapshot()===$before,'Excess rows accepted');
        $textPost['bulkiness_rows']=[];$result=$request($textPost);
        check($pdo->query('SELECT bulkiness_rules_json FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetchColumn()==='[]','Free text removal failed');
        echo "Bulkiness MariaDB: request save/reload, old form, conflict, validation, actual permissions/sysadmin, revoked/inactive actors, owner isolation, audit rollback, removal, PDF rows and repeatable migration passed\n";
    } finally { (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$database.'`'); }
}
