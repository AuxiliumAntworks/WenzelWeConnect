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
$database = 'weconnect_offer_trash_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL,FOREIGN KEY(customer_id) REFERENCES customers(id)) ENGINE=InnoDB");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql','tenant-action-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    // Additional legacy list columns. No production data or schemas are used.
    $pdo->exec("ALTER TABLE offers ADD project_name VARCHAR(100), ADD offer_date DATE, ADD valid_until DATE, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD spot_dispatcher_user_id INT, ADD offer_company_id INT");
    $pdo->exec("ALTER TABLE customers ADD main_customer_number VARCHAR(30)");
    $pdo->exec("ALTER TABLE users ADD name VARCHAR(100), ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE offer_companies (id INT PRIMARY KEY,name VARCHAR(100),number_prefix VARCHAR(10))");
    $pdo->exec("INSERT INTO offer_companies VALUES (1,'Visible company','VC'),(2,'Foreign company','FC'),(3,'Hidden company','HC')");
    $pdo->exec("ALTER TABLE offers ADD currency CHAR(3) NOT NULL DEFAULT 'EUR'");
    $pdo->exec("CREATE TABLE offer_items (id INT PRIMARY KEY,offer_id INT UNSIGNED NOT NULL,item_type VARCHAR(20),title VARCHAR(240),description TEXT,quantity DECIMAL(12,3),unit VARCHAR(40),unit_price DECIMAL(12,2),discount_percent DECIMAL(5,2),tax_rate DECIMAL(5,2),net_total DECIMAL(12,2),is_optional TINYINT,sort_order INT,unit_cost DECIMAL(12,2),calculation_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_block_instances (id INT PRIMARY KEY,offer_id INT UNSIGNED,title VARCHAR(220),sort_order INT,document_sort_order INT,is_enabled TINYINT,data_json TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE offer_freight_tariff_lines (id INT PRIMARY KEY,offer_id INT UNSIGNED,block_instance_id INT NULL,route_label VARCHAR(220),from_text VARCHAR(220),to_text VARCHAR(220),pallet_count INT,quantity DECIMAL(12,3),net_price DECIMAL(12,2),net_total DECIMAL(12,2),sort_order INT,note TEXT,FOREIGN KEY(offer_id) REFERENCES offers(id))");
    $pdo->exec("CREATE TABLE leads (id INT PRIMARY KEY,offer_id INT,customer_id INT,source VARCHAR(40),lead_type_code VARCHAR(40),description TEXT,created_at DATETIME,created_by INT,deleted_at DATETIME NULL)");
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(2,$w,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) VALUES ($w,'offers',1),($g,'offers',1),($w,'tenders.documents',1),($w,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Leser'),(2,$w,'writer','Bearbeiter'),(3,$g,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,1,'offers',2),($w,2,'offers',3),($g,3,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,1),(1,$w,2),(1,$g,3)");
    $pdo->exec("UPDATE tenant_roles SET code='sales_external' WHERE id=1");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES ($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.view',1),($w,1,'offers','action.offers.edit',1),($w,1,'offers','action.offers.internal.send',1)");
    $pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES ($w,1,'own',1)");
    $pdo->exec("INSERT INTO customers (id,name,tenant_id) VALUES (1,'Wenzel Test',$w),(2,'Foreign Test',$g),(3,'Unassigned',NULL)");
    require __DIR__.'/support/tenant_customer_relation_fixture.php';
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (1,1,'OWN-CREATOR','By creator','draft',NULL,$w),(2,1,'OWN-SALES','By sales','draft',NULL,$w),(3,1,'OTHER','Other 100%','draft',NULL,$w),(4,2,'FOREIGN','Foreign','draft',NULL,$g),(5,3,'UNASSIGNED','None','draft',NULL,NULL),(6,1,'HIDDEN','Hidden','draft',NOW(),$w)");
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES ($w,1,1)");
    $pdo->exec("INSERT INTO tenant_offer_assignments VALUES ($w,2,1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (2,$w,'offers',3)");
    $pdo->exec("UPDATE offers SET offer_company_id=CASE WHEN id IN (1,2) THEN 1 WHEN id=6 THEN 3 ELSE 2 END, spot_dispatcher_user_id=CASE WHEN id IN (1,2) THEN 1 ELSE 3 END");
    $pdo->exec("UPDATE users SET name=CASE WHEN id=1 THEN 'Visible person' ELSE 'Private person' END, email='synthetic@example.invalid'");

    $pdo->exec('ALTER TABLE offers ADD hidden_by INT,ADD hidden_reason VARCHAR(255),ADD restored_at DATETIME,ADD restored_by INT,ADD updated_at DATETIME');
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-trash.sql')) as $sql)$pdo->exec($sql);
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.trash.move',1),($w,1,'offers','action.offers.trash.view',1),($w,1,'offers','action.offers.trash.restore',1)");
    $service=new App\Tenancy\TenantOfferTrash($pdo);$reader=new App\Tenancy\TenantOfferReader($pdo);
    // Nutzerauftrag 09.11.2026: zusätzlich globale Berechtigung „Angebote löschen“ (offers.trash); altes offers.delete genügt nicht.
    $pdo->exec('CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100))');
    $pdo->exec('CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id))');
    $pdo->exec("INSERT INTO permissions VALUES(1,'offers.trash'),(2,'offers.delete')");
    $pdo->exec("INSERT INTO roles(id,code,name) VALUES(901,'offer_delete','Angebote löschen'),(902,'sales_internal','Innendienst')");
    $pdo->exec('INSERT INTO role_permissions VALUES(901,1),(902,2)');
    $pdo->exec('INSERT INTO user_roles VALUES(1,902)');
    repairAssert($service->context(1,$w,1,false)===null,'Trash context without offers.trash');
    try{$service->page(1,$w);throw new RuntimeException('Trash page without offers.trash');}catch(DomainException){}
    $pdo->exec('INSERT INTO user_roles VALUES(1,901)');
    $fails=static function(callable $fn,string $type):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $type,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$type);};
    $expected=$service->context(1,$w,1,false);repairAssert($expected!==null,'Owned offer denied');
    foreach([3,4,5,6] as $id)repairAssert($service->context(1,$w,$id,false)===null,'Foreign/unassigned/hidden context exposed');
    $fails(fn()=>$service->change(1,$w,4,false,$expected),DomainException::class);
    $fails(fn()=>$service->change(1,$w,1,false,$expected,str_repeat('a',251)),InvalidArgumentException::class);
    $service->change(1,$w,1,false,$expected,'Test <reason>');
    repairAssert($reader->find(1,$w,1)===null,'Hidden offer still in read path');
    $page=$service->page(1,$w);repairAssert(array_column($page['rows'],'id')===[1],'Trash page scope failed');
    repairAssert($page['rows'][0]['hidden_reason']==='Test <reason>','Reason lost');
    $fails(fn()=>$service->change(1,$w,1,false,$expected),App\Tenancy\PermissionConflict::class);
    $restore=$service->context(1,$w,1,true);repairAssert($restore!==null,'Restore denied');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.trash.restore',0)");
    repairAssert($service->context(1,$w,1,true)===null&&count($service->page(1,$w)['rows'])===1,'Read/restore separation failed');
    $fails(fn()=>$service->change(1,$w,1,true,$restore),DomainException::class);$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("CREATE TRIGGER trash_audit_failure BEFORE INSERT ON tenant_offer_trash_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit failure'");
    $fails(fn()=>$service->change(1,$w,1,true,$restore),PDOException::class);repairAssert($service->context(1,$w,1,true)===$restore,'Audit failure did not rollback');$pdo->exec('DROP TRIGGER trash_audit_failure');
    $service->change(1,$w,1,true,$restore);repairAssert($reader->find(1,$w,1)!==null,'Restore not visible');
    $fails(fn()=>$service->change(1,$w,1,false,$expected),App\Tenancy\PermissionConflict::class);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_trash_audit')->fetchColumn()===2,'Audit count wrong');
    // Nutzerauftrag 25.11.2026: Angebotsseite (offers/show) im Mandantenpfad sendete offer_id/return_to → „Nicht unterstützte Formularfelder.“
    $session=[];
    foreach([false,true] as $restoreForm){
        $fields=$service->showFormFields(1,$w,1,$restoreForm,'rev-1',$session);
        repairAssert(array_keys($fields)===['context','signature'],'Show trash form must only carry signed fields');
        $c=App\Tenancy\PermissionFormContext::verify($fields['context'],$fields['signature'],$session['tenant_permission_form_key'],1);
        repairAssert($c['type']===($restoreForm?'offer_trash_restore':'offer_trash_hide')&&$c['scope']==='offers'&&$c['subject']===1&&$c['tenant']===$w&&$c['workspace']==='rev-1'&&$c['return']==='show','Show trash context wrong');
        repairAssert($service->showFormFields(1,$w,1,!$restoreForm,'rev-1',$session)===[],'Show trash form offered for wrong trash state');
        $service->change(1,$w,1,$restoreForm,$c['expected']);
    }
    repairAssert($reader->find(1,$w,1)!==null,'Show trash hide/restore round trip failed');
    repairAssert($service->showFormFields(1,$w,4,false,'rev-1',$session)===[],'Foreign tenant offer got show trash form');
    $pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w");repairAssert($service->context(1,$w,3,false)===null,'all_read wrote foreign');
    $pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_write' WHERE tenant_id=$w");repairAssert($service->context(1,$w,3,false)!==null,'all_write denied');
    $pdo->exec("UPDATE offers SET title='Literal 100%' WHERE id=6");repairAssert(count($service->page(1,$w,'100%')['rows'])===1&&count($service->page(1,$w,'100_')['rows'])===0,'Search wildcards not literal');
    repairAssert(count($service->page(1,$w,'',6)['rows'])===0,'Cursor not respected');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$fails(fn()=>$service->page(1,$w),DomainException::class);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn()===6,'Offer physically deleted');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");repairAssert($service->context(1,$w,1,false)!==null,'Membership reset failed');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=901');repairAssert($service->context(1,$w,1,false)===null,'Revoked offers.trash still allows trash');
    echo "Tenant trash: object/scope/role gates, hide/restore, read/write separation, stale forms, audit rollback, literal search and membership revocation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
