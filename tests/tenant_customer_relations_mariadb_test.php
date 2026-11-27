<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_customer_relations_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),access_enabled TINYINT)");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','GlobalMind',1)");
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20));INSERT INTO users VALUES(1,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id));INSERT INTO user_tenant_memberships VALUES(1,1,'active'),(1,2,'active')");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT);INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1)');
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED NULL,UNIQUE KEY(tenant_id,id),name VARCHAR(255),main_customer_number VARCHAR(50),street VARCHAR(255),city VARCHAR(150),zip VARCHAR(20),country_code CHAR(2),email VARCHAR(255),phone VARCHAR(80),uid_number VARCHAR(50),address_quality_status VARCHAR(24),address_quality_reason TEXT,address_quality_source VARCHAR(50),status VARCHAR(20),customer_type VARCHAR(20),payment_terms_days INT,invoice_cycle VARCHAR(120),responsible_user_id INT,default_processor_contact_id INT,default_sales_contact_id INT,internal_note TEXT,cas_notes TEXT,general_info TEXT,financial_data TEXT,financial_data_source VARCHAR(120),financial_data_updated_at DATETIME,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)");
    $pdo->exec("INSERT INTO customers(id,tenant_id,name,main_customer_number,status,customer_type,payment_terms_days,invoice_cycle,default_sales_contact_id,internal_note,financial_data,created_at,updated_at) VALUES(1,1,'Shared company','0001','active','customer',30,'monthly',11,'WENZEL-SECRET','WZ-FINANCE',NOW(),NOW()),(2,NULL,'Unassigned company','0002','blocked','prospect',90,NULL,NULL,'UNASSIGNED-SECRET',NULL,NOW(),NOW())");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY,name VARCHAR(180),is_sales TINYINT,is_processor TINYINT,is_active TINYINT)');
    $pdo->exec("INSERT INTO wenzel_contacts VALUES(11,'Wenzel Sales',1,1,1),(12,'Second Contact',1,1,1)");
    $pdo->exec('CREATE TABLE customer_payment_discount_tiers(customer_id INT UNSIGNED,sort_order SMALLINT UNSIGNED,days INT UNSIGNED,discount_percent DECIMAL(5,2));INSERT INTO customer_payment_discount_tiers VALUES(1,10,10,2.00)');
    $children=['offers'=>'offer','leads'=>'lead','tenders'=>'tender','customer_documents'=>'document','revenue_facts'=>'revenue'];
    foreach($children as $table=>$prefix){
        $pdo->exec("CREATE TABLE $table(id BIGINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED,customer_id INT UNSIGNED,CONSTRAINT fk_{$prefix}_tenant_customer FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id))");
        $pdo->exec("ALTER TABLE $table ADD CONSTRAINT fk_{$prefix}_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id)");
        $pdo->exec("INSERT INTO $table VALUES(1,1,1)");
    }
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-customer-relations.sql')) as $sql)$pdo->exec($sql);
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-shared-customer-links.sql')) as $sql)$pdo->exec($sql);
    foreach($children as $table=>$prefix){
        $pdo->exec("INSERT INTO $table VALUES(10,2,2)");
        try{$pdo->exec("INSERT INTO $table VALUES(11,2,99999)");throw new RuntimeException('Missing shared customer accepted: '.$table);}catch(PDOException){}
        try{$pdo->exec("INSERT INTO $table VALUES(12,99999,2)");throw new RuntimeException('Missing tenant accepted: '.$table);}catch(PDOException){}
        repairAssert((int)$pdo->query("SELECT COUNT(*) FROM $table WHERE id=10 AND tenant_id=2 AND customer_id=2")->fetchColumn()===1,'Shared customer without profile rejected');
    }
    $access=new App\Tenancy\TenantOfferAccess($pdo);
    $empty=$access->customer(2,2);
    repairAssert((int)$empty['customer_id']===2 && $empty['internal_note']===null && $empty['payment_terms_days']===null,'Customer access inherited legacy data');
    try{$access->customer(2,99999);throw new RuntimeException('Unknown customer accepted');}catch(DomainException){}
    $relation=new App\Tenancy\TenantCustomerRelation($pdo);
    $shared=$pdo->query('SELECT * FROM customers WHERE id=1')->fetch();
    repairAssert($relation->row(1,1)['internal_note']==='WENZEL-SECRET','Wenzel backfill lost notes');
    repairAssert((int)$relation->row(1,1)['payment_terms_days']===30,'Wenzel payment terms lost');
    repairAssert($relation->row(1,2)===null,'Unassigned customer silently assigned');
    repairAssert($relation->row(2,1)===null,'Foreign tenant received inherited values');
    $g=$relation->overlay($shared,2);
    foreach(App\Tenancy\TenantCustomerRelation::FIELDS as $field)repairAssert($g[$field]===null,'Foreign default leaked: '.$field);
    repairAssert(count($relation->tiers(1,1))===1&&$relation->tiers(2,1)===[],'Discount tiers crossed tenants');
    repairAssert($relation->row(1,1)['potential_amount']===null,'Unknown potential converted to amount');
    $ctx=['actor'=>1,'tenant'=>2,'expected'=>$relation->version(2,1)];
    $pdo->beginTransaction();$relation->checkWrite($ctx,1);
    try{$relation->save($ctx,1,['status'=>'blocked','default_sales_contact_id'=>11],[]);throw new RuntimeException('Foreign internal contact accepted');}catch(RuntimeException $e){if($e->getMessage()==='Foreign internal contact accepted')throw $e;}
    $pdo->rollBack();
    $pdo->exec('INSERT INTO tenant_internal_contacts VALUES(2,12)');
    $pdo->beginTransaction();$relation->checkWrite($ctx,1);
    $relation->save($ctx,1,['status'=>'blocked','payment_terms_days'=>60,'invoice_cycle'=>'quarterly','default_sales_contact_id'=>12,'internal_note'=>'GM-SECRET'],[['days'=>20,'discount_percent'=>'1.50']]);$pdo->commit();
    repairAssert($relation->row(1,1)['internal_note']==='WENZEL-SECRET'&&$relation->row(2,1)['internal_note']==='GM-SECRET','Tenant write overwrote other relation');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn()===2,'Shared customer duplicated');
    repairAssert($pdo->query('SELECT internal_note FROM customers WHERE id=1')->fetchColumn()==='WENZEL-SECRET','Legacy snapshot overwritten');
    foreach($children as $table=>$prefix)$pdo->exec("INSERT INTO $table VALUES(2,2,1)");
    // Same shared customer can own tenant-specific child records on both sides.
    foreach($children as $table=>$prefix)repairAssert((int)$pdo->query("SELECT COUNT(*) FROM $table WHERE customer_id=1")->fetchColumn()===2,'Relationship FK not used: '.$table);
    $pdo->beginTransaction();try{$relation->checkWrite($ctx,1);throw new RuntimeException('Stale relation accepted');}catch(RuntimeException $e){repairAssert($e->getCode()===409,'Wrong stale form result');}finally{$pdo->rollBack();}
    $current=['actor'=>1,'tenant'=>2,'expected'=>$relation->version(2,1)];
    $pdo->exec("CREATE TRIGGER deny_relation_audit BEFORE INSERT ON customer_tenant_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rollback'");
    $pdo->beginTransaction();try{$relation->checkWrite($current,1);$relation->save($current,1,['status'=>'active','internal_note'=>'ROLLBACK'],[]);throw new RuntimeException('Audit failure not raised');}catch(PDOException){}finally{$pdo->rollBack();}
    repairAssert($relation->row(2,1)['internal_note']==='GM-SECRET'&&count($relation->tiers(2,1))===1,'Audit failure left partial state');
    $pdo->exec('DROP TRIGGER deny_relation_audit');
    $pdo->exec("CREATE TABLE customer_system_numbers(customer_id INT,system_code VARCHAR(20),customer_number VARCHAR(50));CREATE TABLE customer_external_ids(customer_id INT,source VARCHAR(40),is_active TINYINT,source_customer_number VARCHAR(80),external_address_id VARCHAR(80))");
    $w=App\Services\CustomerListService::data($pdo,['status'=>'active'],true,['tenant'=>1,'actor'=>1]);
    $g=App\Services\CustomerListService::data($pdo,['status'=>'blocked'],true,['tenant'=>2,'actor'=>1]);
    repairAssert(array_column($w['customers'],'id')===[1]&&array_column($g['customers'],'id')===[1],'List status filter used shared legacy status');
    repairAssert($w['customers'][0]['sales_contact_name']==='Wenzel Sales'&&$g['customers'][0]['sales_contact_name']==='Second Contact','List salesperson crossed tenant');
    $export=App\Services\CustomerListExportService::rows($g);
    repairAssert(!str_contains(json_encode($export),'Wenzel Sales')&&str_contains(json_encode($export),'Second Contact'),'Export used another tenant data');
    $search=new App\Tenancy\TenantCustomerSearch($pdo);
    repairAssert($search->search(2,'Shared')===[], 'Blocked relation selectable by default');
    repairAssert(array_column($search->search(1,'Unassigned'),'id')===[2] && array_column($search->search(1,'',2),'id')===[2], 'Shared identity without tenant extras missing from query or ID lookup');
    repairAssert($search->search(1,'',2)[0]['default_sales_contact_id']===0, 'Shared identity inherited private salesperson');
    $pdo->exec("UPDATE customer_tenant_relations SET status='active' WHERE tenant_id=2 AND customer_id=1");
    repairAssert($search->search(2,'Shared')[0]['default_sales_contact_id']===12,'Lookup returned another tenant salesperson');
    repairAssert(!str_contains(json_encode($search->search(2,'')),'SECRET'),'Lookup leaked notes');
    $pdo->exec("UPDATE customer_tenant_relations SET status='archived' WHERE tenant_id=1 AND customer_id=1");
    repairAssert($search->search(1,'',1)===[], 'Selected ID bypassed archived relation');
    repairAssert($search->search(1,'Shared')===[]&&count($search->search(2,'Shared'))===1,'Archived status crossed tenant');
    $pdo->exec('ALTER TABLE customers ADD parent_customer_id INT');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_SESSION=['user_id'=>1];$_GET=[];
    $workspace=new App\Tenancy\TenantWorkspace($pdo);$state=$workspace->state(1,$_SESSION);$workspace->select(1,2,$state['revision'],$_SESSION);
    repairAssert(App\Services\CustomerHierarchyService::find($pdo,1)['status']==='active','Hierarchy used legacy or foreign relation status');
    repairAssert(App\Services\CustomerHierarchyService::find($pdo,2)['status']===null,'Hierarchy fell back to unassigned legacy status');
    $pdo->exec('UPDATE customers SET parent_customer_id=1 WHERE id=2');
    repairAssert(array_column(App\Services\CustomerHierarchyService::ancestors($pdo,2),'id')===[1],'Shared parent missing');
    repairAssert(array_column(App\Services\CustomerHierarchyService::descendants($pdo,1),'id')===[2],'Shared descendant without profile missing');
    repairAssert(App\Services\CustomerHierarchyService::parentError($pdo,1,2)!==null,'Shared hierarchy cycle accepted');
    $state=$workspace->state(1,$_SESSION);$workspace->select(1,1,$state['revision'],$_SESSION);
    repairAssert(array_column(App\Services\CustomerHierarchyService::ancestors($pdo,2),'id')===[1],'Tenant switch changed shared relationship');
    $state=$workspace->state(1,$_SESSION);$workspace->select(1,2,$state['revision'],$_SESSION);

    if(defined('TENANT_CUSTOMER_RESPONSIBILITY_TEST')){require __DIR__.'/support/tenant_customer_responsibility_cases.php';return;}
    if(defined('TENANT_CUSTOMER_REVERSE_MIRROR_TEST')){require __DIR__.'/support/tenant_legacy_customer_reverse_mirror_cases.php';return;}
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=2");
    $pdo->beginTransaction();try{$relation->checkWrite(['actor'=>1,'tenant'=>2,'expected'=>$relation->version(2,1)],1);throw new RuntimeException('Revoked membership accepted');}catch(DomainException){}finally{$pdo->rollBack();}
    echo "Customer relations: migration, shared identity, private values/discounts/contacts, foreign-key ownership, optimistic conflict, atomic audit, list/search/export isolation and revocation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
