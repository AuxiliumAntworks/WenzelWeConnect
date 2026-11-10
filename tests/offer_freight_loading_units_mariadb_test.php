<?php
declare(strict_types=1);
namespace App\Services {
    function current_user_id(): int { return (int)($_SESSION['user_id'] ?? 1); }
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
    $runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-loadingunits';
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
        session_start(); $_SESSION['user_id']=(int)($payload['post']['test_actor'] ?? 1); $_POST=$payload['post'];
        // Match the real route's already-prepared schema before entering a transaction.
        App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        try { (new App\Services\OfferFreightSaveService())->handle($pdo,1,11,0); } catch (DomainException $e) { echo json_encode(['error'=>$e->getMessage()]); exit; }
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
        $result=$request($post+['matrix_import_price_basis'=>'FP']);check(str_contains($result['url'],'excel_imported=1'),'Fixture import failed');
        $matrix=$pdo->query('SELECT * FROM offer_freight_matrices ORDER BY id DESC LIMIT 1')->fetch();$setId=(int)$matrix['source_tariff_set_id'];

        $weightPost=['action'=>'save_offer_matrix','tariff_set_id'=>(string)$setId,'matrix_basis_present'=>'1','matrix_basis_weight_from'=>'125.50','matrix_basis_weight_to'=>'24000','matrix_basis_pallet_type_code'=>'KG'];
        $result=$request($weightPost);
        $data=App\Services\OfferBlockInstanceService::data($pdo,11);
        check(($data['freight_matrix_basis_weight_from']??null)==='125.50','Weight from lost: '.json_encode($data));
        check(($data['freight_matrix_basis_weight_to']??null)==='24000','Weight to lost');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        check((float)$saved['weight_from_kg']===125.5 && (float)$saved['weight_to_kg']===24000.0,'Snapshot weights lost');
        $render=proc_open([PHP_BINARY,__DIR__.'/support/offer_freight_basis_page.php','stored'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        fwrite($pipes[0],json_encode($data,JSON_THROW_ON_ERROR));fclose($pipes[0]);
        $html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        check(proc_close($render)===0 && $err==='','Render failed: '.$err);
        $dom=new DOMDocument();@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
        $selected=$xpath->query('//select[@name="matrix_basis_pallet_type_code"]/option[@selected]')->item(0);
        check($selected && $selected->getAttribute('value')==='KG','Saved load unit reset to catalog selection');
        foreach(['from'=>'125.50','to'=>'24000'] as $suffix=>$expected){
            $input=$xpath->query('//input[@name="matrix_basis_weight_'.$suffix.'"]')->item(0);
            check($input && $input->getAttribute('value')===$expected,'Saved weight missing from form');
        }
        $scopePost=array_replace($weightPost, ['matrix_basis_scope_mode'=>'composed_v1',
            'matrix_basis_country_code'=>'DE','matrix_basis_pallet_type_code'=>'EUP',
            'matrix_basis_pallet_length_cm'=>'120','matrix_basis_pallet_width_cm'=>'80','matrix_basis_pallet_height_cm'=>'200',
            'matrix_basis_weight_from'=>'','matrix_basis_weight_to'=>'600','matrix_basis_country_scope'=>'Tampered scope']);
        $request($scopePost);
        $data=App\Services\OfferBlockInstanceService::data($pdo,11);
        $expectedScope='Deutschland · 120 × 80 × 200 cm · bis 600 kg · Europalette (EUP)';
        check($data['freight_matrix_basis_country_scope']===$expectedScope,'Composed scope not saved authoritatively');
        check($data['freight_matrix_basis_country_code']==='DE','Destination override not saved');
        check($pdo->query('SELECT country_code FROM freight_tariff_sets WHERE id='.$setId)->fetchColumn()==='AT','Source tariff changed with offer override');
        $saved=$pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.(int)$matrix['id'])->fetch();
        check($saved['destination_label']===$expectedScope,'Snapshot scope missing');
        $render=proc_open([PHP_BINARY,__DIR__.'/support/offer_freight_basis_page.php','stored'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        fwrite($pipes[0],json_encode($data,JSON_THROW_ON_ERROR));fclose($pipes[0]);
        $html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        check(proc_close($render)===0 && $err==='', 'Composed scope reload failed');
        check(str_contains($html,htmlspecialchars($expectedScope,ENT_QUOTES,'UTF-8')),'Reloaded form loses composed scope');
        $dom=new DOMDocument();@$dom->loadHTML($html);$xp=new DOMXPath($dom);
        check($xp->query('//select[@name="freight_destination_country"]/option[@selected]')->item(0)->getAttribute('value')==='DE','Reloaded import destination lost');
        check($xp->query('//select[@name="matrix_basis_country_code"]/option[@selected]')->item(0)->getAttribute('value')==='DE','Reloaded matrix destination lost');
        $request(array_replace($scopePost,['matrix_basis_scope_mode'=>'','matrix_basis_country_scope'=>'Legacy open form']));
        check(App\Services\OfferBlockInstanceService::data($pdo,11)['freight_matrix_basis_country_scope']==='Legacy open form','Older open form contract changed');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Other offer modified');

        // Complete real matrix save/reload, isolated from other offers and tariff prices.
        $pdo->exec("CREATE TABLE offer_blocks(id INT PRIMARY KEY,name VARCHAR(80),code VARCHAR(80),block_type VARCHAR(80),config_json LONGTEXT)");
        $pdo->exec("INSERT INTO offer_blocks VALUES(1,'Frachtkosten','freight.table','table','{}')");
        $pdo->exec('ALTER TABLE offer_block_instances ADD block_id INT, ADD is_enabled INT DEFAULT 1');
        $pdo->exec('UPDATE offer_block_instances SET block_id=1 WHERE id=11');
        $base=$scopePost;
        $base['matrix_basis_loading_units_present']='1';
        $base['matrix_basis_loading_units']=['EUP','IBC'];
        $base['matrix_basis_loading_units_revision']=App\Services\OfferFreightLoadingUnits::revision(1,11,App\Services\OfferBlockInstanceService::data($pdo,11));
        $pricesBefore=$pdo->query('SELECT id,quantity,net_price,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll();
        $tariffBefore=$pdo->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll();
        $result=$request($base);check(str_contains($result['url']??'','customer_matrix_saved=1'),'Multi save failed: '.json_encode($result));
        $data=App\Services\OfferBlockInstanceService::data($pdo,11);
        check(array_column($data[App\Services\OfferFreightLoadingUnits::DATA]??[],'short_label')===['EUP','IBC'],'Multiple units not saved');
        check(str_contains($data['freight_matrix_basis_country_scope'],'Europalette (EUP), IBC Container (IBC)'),'Scope misses selected units');
        $render=proc_open([PHP_BINARY,__DIR__.'/support/offer_freight_basis_page.php','stored'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
        fwrite($pipes[0],json_encode($data,JSON_THROW_ON_ERROR));fclose($pipes[0]);$html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        check(proc_close($render)===0&&$err==='','Reload failed');
        $dom=new DOMDocument();@$dom->loadHTML($html);$xp=new DOMXPath($dom);$selected=[];
        foreach($xp->query('//input[@name="matrix_basis_loading_units[]"][@checked]') as $input)$selected[]=$input->getAttribute('value');
        check($selected===['EUP','IBC'],'Reloaded form lost selected units');

        check($pricesBefore===$pdo->query('SELECT id,quantity,net_price,net_total FROM offer_freight_tariff_lines ORDER BY id')->fetchAll(),'Price or quantity changed');
        check($tariffBefore===$pdo->query('SELECT * FROM freight_tariff_prices ORDER BY id')->fetchAll(),'Master prices changed');
        $result=$request($base);check(isset($result['error']),'Stale form overwrote saved selection');
        $base['matrix_basis_loading_units_revision']=App\Services\OfferFreightLoadingUnits::revision(1,11,$data);
        $pdo->exec("UPDATE freight_pallet_types SET name='Changed catalog',short_label='OTHER',is_active=0 WHERE code='EUP'");
        $result=$request($base);check(isset($result['url']),'Saved inactive unit not retained');
        check(App\Services\OfferBlockInstanceService::data($pdo,11)[App\Services\OfferFreightLoadingUnits::DATA]===$data[App\Services\OfferFreightLoadingUnits::DATA],'Saved names were refreshed');
        $result=$request(array_replace($base,['matrix_basis_loading_units'=>['FORGED']]));check(isset($result['error']),'Unknown unit accepted');
        $result=$request(array_replace($base,['test_actor'=>'3']));check(isset($result['error']),'Inactive account accepted');
        $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
        $result=$request($base);check(isset($result['error']),'Role revocation accepted');
        $pdo->exec('INSERT INTO user_roles VALUES(1,1)');
        $result=$request(array_replace($base,['test_actor'=>'2']));check(isset($result['url']),'Ordinary authorized editor rejected');
        $legacy=$scopePost;$legacy['matrix_basis_pallet_type_code']='KG';
        $request($legacy);
        check(App\Services\OfferBlockInstanceService::data($pdo,11)[App\Services\OfferFreightLoadingUnits::DATA]===$data[App\Services\OfferFreightLoadingUnits::DATA],'Older form cleared units');
        $result=$request(array_replace($base,['matrix_basis_loading_units'=>['IBC']]));check(isset($result['url']),'Removing unit failed');
        $data=App\Services\OfferBlockInstanceService::data($pdo,11);
        check(array_column($data[App\Services\OfferFreightLoadingUnits::DATA],'code')===['IBC'],'Removal lost on reload');
        $base['matrix_basis_loading_units_revision']=App\Services\OfferFreightLoadingUnits::revision(1,11,$data);
        $result=$request(array_replace($base,['matrix_basis_loading_units'=>[]]));check(isset($result['url']),'Empty selection failed');
        check(App\Services\OfferBlockInstanceService::data($pdo,11)[App\Services\OfferFreightLoadingUnits::DATA]===[],'Explicit empty selection lost');
        check($pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=22 ORDER BY id')->fetchAll()===$untouched,'Foreign offer modified');
        check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.freight_loading_units.changed'")->fetchColumn()===3,'Audit events missing or duplicated');

        $base['matrix_basis_loading_units_revision']=App\Services\OfferFreightLoadingUnits::revision(1,11,App\Services\OfferBlockInstanceService::data($pdo,11));
        $request(array_replace($base,['matrix_basis_loading_units'=>['IBC']]));
        $result=$request($post+['matrix_import_price_basis'=>'FP']);check(str_contains($result['url']??'','excel_imported=1'),'Reimport failed');
        $reimported=App\Services\OfferBlockInstanceService::data($pdo,11);
        check(App\Services\OfferFreightLoadingUnits::snapshot($reimported)===null&&$reimported['freight_matrix_basis_pallet_type_code']==='IBC','Reimport retains obsolete multi-selection');
        echo "PASS loading units: actual save/reload, catalog snapshots, stale form, removal/empty, legacy forms, unchanged prices, sysadmin/editor/inactive/revoked roles and offer isolation\n";

    }finally{$pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');}
}
