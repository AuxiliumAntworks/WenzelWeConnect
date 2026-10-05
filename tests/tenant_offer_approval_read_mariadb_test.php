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
$runtime = getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)===1,'Invalid synthetic runtime path');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_offer_approval_read_'.bin2hex(random_bytes(6));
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


    $pdo->exec("CREATE TABLE IF NOT EXISTS tenant_workspace_releases(tenant_id BIGINT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec("ALTER TABLE offers ADD approval_status VARCHAR(30) DEFAULT 'not_requested', ADD approval_mode VARCHAR(10) DEFAULT 'all', ADD approval_responsible_contact_id INT, ADD approval_note TEXT");
    $pdo->exec("ALTER TABLE users ADD username VARCHAR(100)");
    $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100),email VARCHAR(100))");
    $pdo->exec("INSERT INTO wenzel_contacts VALUES(10,'Anna Historical','anna@example.invalid'),(20,'Zora Historical','zora@example.invalid')");
    $pdo->exec("CREATE TABLE offer_approvals(id INT PRIMARY KEY,offer_id INT,approver_contact_id INT,status VARCHAR(30),decided_by_user_id INT,comment TEXT,decided_at DATETIME)");
    $pdo->exec("INSERT INTO offer_approvals VALUES(1,1,20,'pending',NULL,'Unchanged',NULL),(2,1,10,'approved',2,'Approved before migration','2026-09-10 12:30:00'),(3,4,10,'pending',NULL,'Foreign secret',NULL),(4,6,10,'pending',NULL,'Hidden secret',NULL)");
    $pdo->exec("CREATE TABLE offer_approval_log(id INT PRIMARY KEY,offer_id INT,user_id INT,responsible_contact_id INT,created_at DATETIME,action VARCHAR(60),note TEXT)");
    $pdo->exec("INSERT INTO offer_approval_log VALUES(1,1,2,10,'2026-09-10 12:30:00','approved_partial','Old audit'),(2,4,2,10,'2026-09-11 12:30:00','requested','Foreign audit')");
    $pdo->exec("CREATE TABLE offer_mail_log(id INT PRIMARY KEY,offer_id INT,created_at DATETIME,subject TEXT)");
    $s=$pdo->prepare('INSERT INTO offer_mail_log VALUES(?,?,?,?)');
    for($i=1;$i<=22;$i++)$s->execute([$i,1,'2026-09-10 12:30:00','Own mail '.$i]);
    $s->execute([23,4,'2026-09-11 12:30:00','Foreign mail']);
    $pdo->exec("UPDATE offers SET approval_status='requested',approval_mode='any',approval_responsible_contact_id=20,approval_note='Original note' WHERE id=1");
    $pdo->exec("UPDATE offers SET approval_status='approved',approval_responsible_contact_id=10 WHERE id=2");
    $service=new App\Tenancy\TenantOfferApprovalReadService($pdo);
    $read=static function(int $id=1,int $actor=1,?int $tenant=null)use($service,$pdo,$w):array {
        $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
        try{return $service->data($actor,$tenant??$w,$id);}finally{$pdo->rollBack();}
    };
    $deny=static function(Closure $operation,string $label):void {try{$operation();throw new LogicException('Allowed: '.$label);}catch(DomainException){}};
    $snapshot=static function()use($pdo):string {
        $all=[];
        foreach(['offers','offer_approvals','offer_approval_log','offer_mail_log'] as $table)$all[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();
        return hash('sha256',json_encode($all,JSON_THROW_ON_ERROR));
    };
    $before=$snapshot();
    $deny(fn()=>$read(),'view alone grants approval');
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.approval.view',1)");
    $result=$read();
    repairAssert($result['offer']['id']===1 && $result['offer']['customer_name']==='Wenzel Test','Wrong offer or shared customer');
    repairAssert(array_column($result['approvalRows'],'id')===[2,1],'Historical ordering lost');
    repairAssert($result['approvalRows'][0]['comment']==='Approved before migration','Decision history lost');
    repairAssert($result['approvalMode']==='any' && $result['approvalCounts']===['total'=>2,'pending'=>1,'approved'=>1,'rejected'=>0,'not_required'=>0],'Mode/counts changed');
    repairAssert(count($result['logs'])===1 && $result['logs'][0]['note']==='Old audit','Wrong audit');
    repairAssert(count($result['mailLogs'])===20 && $result['mailLogs'][0]['id']===22 && $result['mailLogs'][19]['id']===3,'Mail history scope/limit changed');
    require __DIR__.'/support/tenant_offer_approval_history_cases.php';
    require __DIR__.'/support/tenant_offer_mail_history_cases.php';
    require __DIR__.'/support/tenant_offer_approval_contacts_cases.php';
    require __DIR__.'/support/tenant_offer_approval_page_cases.php';
    repairAssert($read(2)['approvalRows']===[],'Historical missing rows were synthesized');
    foreach([3,4,5,6,999] as $id)$deny(fn()=>$read($id),'other/foreign/null/hidden/missing');
    $deny(fn()=>$read(1,1,$g),'wrong tenant');
    $pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w AND role_id=1");
    repairAssert($read(3)['offer']['id']===3,'All-read lacks approval read');
    $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=$w AND action_code='action.offers.view'");
    $deny(fn()=>$read(),'approval without offer view');
    $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=$w AND action_code='action.offers.view'");
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.view',0)");
    $deny(fn()=>$read(),'personal approval denial');
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny(fn()=>$read(),'locked account');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$deny(fn()=>$read(),'revoked membership');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny(fn()=>$read(),'workspace off');
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
    $pdo->exec("INSERT INTO roles(id,code,name) VALUES(90,'sysadmin','Sysadmin'); INSERT INTO user_roles(user_id,role_id) VALUES(3,90)");
    repairAssert($read(1,3)['approvalCounts']['total']===2,'Global Sysadmin without membership denied');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny(fn()=>$read(1,3),'locked Sysadmin');
    $pdo->exec("UPDATE users SET status='active' WHERE id=3");
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny(fn()=>$read(1,3),'Sysadmin cannot bypass workspace release');
    $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
    $pdo->exec("DELETE FROM user_roles WHERE user_id=3");$deny(fn()=>$read(1,3),'Sysadmin role revoked');
    $pdo->exec("UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'");$deny(fn()=>$read(),'policy off');
    repairAssert($snapshot()===$before,'Read path modified historical data');
    echo "PASS: approval read needs view + approval.view; own/all-read, foreign/hidden, history/counts/mail limit, no backfill, Sysadmin, live revocation, gates and read-only preservation.\n";
} finally { $pdo->exec('DROP DATABASE `'.$database.'`'); }
