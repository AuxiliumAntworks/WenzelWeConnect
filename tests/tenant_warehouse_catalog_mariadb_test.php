<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});

function warehouseCatalogDbAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime=getenv('WECONNECT_TEST_MARIADB_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid;
warehouseCatalogDbAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
warehouseCatalogDbAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
warehouseCatalogDbAssert(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$database='weconnect_warehouse_catalog_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB;INSERT INTO users VALUES(1,\'active\')');
    $pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60)); CREATE TABLE user_roles(user_id INT,role_id INT); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80)); CREATE TABLE role_permissions(role_id INT,permission_id INT); INSERT INTO roles VALUES(1,'settings','Settings');INSERT INTO user_roles VALUES(1,1);INSERT INTO permissions VALUES(1,'settings.manage');INSERT INTO role_permissions VALUES(1,1)");
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32) UNIQUE,name VARCHAR(190)) ENGINE=InnoDB;INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','GlobalMind')");
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT) ENGINE=InnoDB');
    $insert=$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');
    foreach(['warehouse_logistics_locations_json'=>'[{"name":"Graz","order_email":"orders@example.invalid"}]','warehouse_logistics_services_json'=>'["Einlagern"]','warehouse_logistics_module_types_text'=>'custom | Wenzel-Modul','warehouse_logistics_unit_options_text'=>'custom | per_crate | je Kiste','warehouse_logistics_storage_types_text'=>'Kühlhaus | Gekühlt'] as $key=>$value)$insert->execute([$key,$value]);
    $migration=(string)file_get_contents(dirname(__DIR__).'/_database/migrations/354_tenant_warehouse_catalogs.sql');
    $migrate=static function()use($pdo,$migration):void{foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);};
    $migrate();
    warehouseCatalogDbAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalogs')->fetchColumn()===1,'Legacy catalog was assigned to another tenant.');
    $pdo->beginTransaction();$catalog=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);$pdo->commit();
    warehouseCatalogDbAssert($catalog['definitions']['custom']['label']==='Wenzel-Modul'&&$catalog['definitions']['custom']['units']['per_crate']==='je Kiste'&&$catalog['locations'][0]['order_email']==='orders@example.invalid','Wenzel catalog was not captured.');
    warehouseCatalogDbAssert(App\Services\SettingsReader::offer($pdo,'warehouse_logistics_module_types_text')==='custom | Wenzel-Modul','Runtime did not read migrated tenant catalog.');
    $settings=new App\Tenancy\TenantWarehouseCatalogSettings($pdo);warehouseCatalogDbAssert($settings->ready(),'Tenant settings did not detect the migrated schema.');
    $panel=$settings->load(1);warehouseCatalogDbAssert($panel['configured']&&$panel['revision']===1&&str_contains($panel['locationsText'],'orders@example.invalid'),'Tenant settings did not load the captured Wenzel values.');
    $settings->save(1,1,1,['locations'=>'Wien | wien@example.invalid | Lager Wien','services'=>"Prüfen\nEinlagern",'module_types_text'=>'custom | Eigener Mandantenbaustein','unit_options_text'=>'custom | per_crate | je Kiste','storage_types_text'=>'Kühlhaus | Gekühlt']);
    warehouseCatalogDbAssert(App\Services\SettingsReader::offer($pdo,'warehouse_logistics_module_types_text')==='custom | Eigener Mandantenbaustein','Settings save did not refresh runtime catalog.');
    warehouseCatalogDbAssert($settings->load(1)['revision']===2&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalog_audit')->fetchColumn()===1,'Tenant catalog save or audit failed.');
    $post=['services'=>"Prüfen\nEinlagern",'module_types_text'=>'custom | Eigener Mandantenbaustein','unit_options_text'=>'custom | per_crate | je Kiste','storage_types_text'=>'Kühlhaus | Gekühlt'];
    $hours=['mon'=>[['from'=>'07:00','to'=>'12:00'],['from'=>'13:00','to'=>'16:00']],'tue'=>[],'wed'=>null,'thu'=>null,'fri'=>null];
    $post['locations_payload']=json_encode([['name'=>'Wien','order_email'=>'wien@example.invalid','order_email_name'=>'Lager Wien','street'=>'Teststraße 12','postal_code'=>'00123','city'=>'Wien','country_code'=>'AT','delivery_hours'=>$hours]],JSON_THROW_ON_ERROR);
    $settings->save(1,1,2,$post);
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['delivery_hours']['mon'][1]['to']==='16:00','Delivery windows did not survive save/reload.');
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['delivery_hours']['tue']===[],'Closed day did not survive save/reload.');
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['street']==='Teststraße 12' && $settings->load(1)['locations'][0]['postal_code']==='00123' && $settings->load(1)['locations'][0]['city']==='Wien','Address not saved/reloaded');
    $settings->save(1,1,3,['locations'=>'Wien | wien@example.invalid | Lager Wien']+array_diff_key($post,['locations_payload'=>true]));
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['delivery_hours']['mon'][0]['from']==='07:00','Legacy form overwrote delivery hours.');
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['street']==='Teststraße 12','Legacy text form erased address');
    $pdo->beginTransaction();$snapshot=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);$pdo->commit();
    warehouseCatalogDbAssert($snapshot['locations'][0]['name']==='Wien'&&$snapshot['locations'][0]['order_email']==='wien@example.invalid','Warehouse offer catalog changed location selection.');
    try{$settings->save(1,1,1,['locations'=>'','services'=>'','module_types_text'=>'','unit_options_text'=>'','storage_types_text'=>'']);throw new RuntimeException('Stale catalog revision accepted');}catch(App\Tenancy\PermissionConflict){}
    $pdo->beginTransaction();try{(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(2,['blocks'=>[['block_code'=>'warehouse.logistics']]]);throw new RuntimeException('Unconfigured tenant accepted Wenzel catalog');}catch(DomainException){}finally{if($pdo->inTransaction())$pdo->rollBack();}
    $before=(string)$pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=1')->fetchColumn();
    $pdo->exec("UPDATE offer_settings SET setting_value='changed | Changed' WHERE setting_key='warehouse_logistics_module_types_text'");$migrate();
    warehouseCatalogDbAssert((string)$pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=1')->fetchColumn()===$before,'Repeated migration overwrote the tenant catalog.');
    $external=[['name'=>'Wien','address'=>'Externe Straße 8, 1010 Wien, Österreich','delivery_hours'=>['fri'=>[['from'=>'09:00','to'=>'15:00']]]]];
    $externalPost=$post+['external_locations_payload'=>json_encode($external,JSON_THROW_ON_ERROR)];
    $settings->save(1,1,$settings->load(1)['revision'],$externalPost);
    warehouseCatalogDbAssert($settings->load(1)['externalLocations'][0]['address']===$external[0]['address'],'External address not saved');
    $pdo->beginTransaction();$externalSnapshot=(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(1,['blocks'=>[['block_code'=>'warehouse.logistics']]]);$pdo->commit();
    warehouseCatalogDbAssert($externalSnapshot['external_locations'][0]['delivery_hours']['fri'][0]['from']==='09:00','External hours absent from snapshot');
    $settings->save(1,1,$settings->load(1)['revision'],$post);
    warehouseCatalogDbAssert($settings->load(1)['externalLocations'][0]['name']==='Wien','Old form erased external catalog');
    $oldJson=$post;$oldRows=json_decode($post['locations_payload'],true);foreach($oldRows as &$row)foreach(['street','postal_code','city','country_code'] as $field)unset($row[$field]);unset($row);$oldJson['locations_payload']=json_encode($oldRows,JSON_THROW_ON_ERROR);
    $settings->save(1,1,$settings->load(1)['revision'],$oldJson);
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['street']==='Teststraße 12','Old JSON form erased address');
    warehouseCatalogDbAssert($settings->load(1)['locations'][0]['country_code']==='AT','Old form erased country');
    $beforeFailure=$settings->load(1);$auditCount=(int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalog_audit')->fetchColumn();
    $badPost=$externalPost;$badPost['external_locations_payload']='[{"name":"Bad","address":"X","delivery_hours":{"mon":[{"from":"12:00","to":"09:00"}]}}]';
    try{$settings->save(1,1,$beforeFailure['revision'],$badPost);throw new RuntimeException('Invalid external times saved');}catch(InvalidArgumentException){}
    warehouseCatalogDbAssert($settings->load(1)===$beforeFailure&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalog_audit')->fetchColumn()===$auditCount,'Validation failure was not atomic');
    $badAddress=$post;$badRows=json_decode($post['locations_payload'],true);$badRows[0]['city']=['invalid'];$badAddress['locations_payload']=json_encode($badRows,JSON_THROW_ON_ERROR);
    try{$settings->save(1,1,$beforeFailure['revision'],$badAddress);throw new RuntimeException('Invalid address saved');}catch(InvalidArgumentException){}
    warehouseCatalogDbAssert($settings->load(1)===$beforeFailure&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalog_audit')->fetchColumn()===$auditCount,'Address failure not atomic');
    $badCountry=$post;$badRows=json_decode($post['locations_payload'],true);$badRows[0]['country_code']='ZZ';$badCountry['locations_payload']=json_encode($badRows,JSON_THROW_ON_ERROR);
    try{$settings->save(1,1,$beforeFailure['revision'],$badCountry);throw new RuntimeException('Unknown country saved');}catch(InvalidArgumentException){}
    warehouseCatalogDbAssert($settings->load(1)===$beforeFailure,'Unknown country changed catalog');
    $pdo->exec("INSERT INTO users VALUES(2,'active'),(3,'active'),(4,'blocked'); INSERT INTO roles VALUES(2,'sysadmin','Sysadmin'),(3,'viewer','Viewer'); INSERT INTO user_roles VALUES(2,2),(3,3),(4,2)");
    foreach([3,4] as $actor){try{$settings->save($actor,1,$settings->load(1)['revision'],$externalPost);throw new RuntimeException('Unprivileged/inactive actor saved');}catch(DomainException){}}
    $settings->save(2,1,$settings->load(1)['revision'],$externalPost);
    $_SESSION=['user_id'=>'2','superadmin_view_role_id'=>3];
    try{$settings->save(2,1,$settings->load(1)['revision'],$externalPost);throw new RuntimeException('Role view bypassed');}catch(DomainException){}$_SESSION=[];
    $pdo->exec('DELETE FROM user_roles WHERE user_id=2');
    try{$settings->save(2,1,$settings->load(1)['revision'],$externalPost);throw new RuntimeException('Revoked Sysadmin saved');}catch(DomainException){}
    $beforeFailure=$settings->load(1);
    $pdo->exec("CREATE TRIGGER reject_warehouse_audit BEFORE INSERT ON tenant_warehouse_catalog_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
    try{$settings->save(1,1,$beforeFailure['revision'],$post);throw new RuntimeException('Audit failure ignored');}catch(PDOException){}
    warehouseCatalogDbAssert($settings->load(1)===$beforeFailure,'Audit failure did not roll back catalog');
    $pdo->exec('DROP TRIGGER reject_warehouse_audit');
    echo "Tenant warehouse catalog: Wenzel-only migration, isolated capture and idempotence passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
