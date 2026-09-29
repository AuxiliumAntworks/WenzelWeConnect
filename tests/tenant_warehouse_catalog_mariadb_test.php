<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});

function warehouseCatalogDbAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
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
    $settings=new App\Tenancy\TenantWarehouseCatalogSettings($pdo);warehouseCatalogDbAssert($settings->ready(),'Tenant settings did not detect the migrated schema.');
    $panel=$settings->load(1);warehouseCatalogDbAssert($panel['configured']&&$panel['revision']===1&&str_contains($panel['locationsText'],'orders@example.invalid'),'Tenant settings did not load the captured Wenzel values.');
    $settings->save(1,1,1,['locations'=>'Wien | wien@example.invalid | Lager Wien','services'=>"Prüfen\nEinlagern",'module_types_text'=>'custom | Eigener Mandantenbaustein','unit_options_text'=>'custom | per_crate | je Kiste','storage_types_text'=>'Kühlhaus | Gekühlt']);
    warehouseCatalogDbAssert($settings->load(1)['revision']===2&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_warehouse_catalog_audit')->fetchColumn()===1,'Tenant catalog save or audit failed.');
    try{$settings->save(1,1,1,['locations'=>'','services'=>'','module_types_text'=>'','unit_options_text'=>'','storage_types_text'=>'']);throw new RuntimeException('Stale catalog revision accepted');}catch(App\Tenancy\PermissionConflict){}
    $pdo->beginTransaction();try{(new App\Tenancy\TenantOfferPdfWarehouseCatalog($pdo))->capture(2,['blocks'=>[['block_code'=>'warehouse.logistics']]]);throw new RuntimeException('Unconfigured tenant accepted Wenzel catalog');}catch(DomainException){}finally{if($pdo->inTransaction())$pdo->rollBack();}
    $before=(string)$pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=1')->fetchColumn();
    $pdo->exec("UPDATE offer_settings SET setting_value='changed | Changed' WHERE setting_key='warehouse_logistics_module_types_text'");$migrate();
    warehouseCatalogDbAssert((string)$pdo->query('SELECT values_json FROM tenant_warehouse_catalogs WHERE tenant_id=1')->fetchColumn()===$before,'Repeated migration overwrote the tenant catalog.');
    echo "Tenant warehouse catalog: Wenzel-only migration, isolated capture and idempotence passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
