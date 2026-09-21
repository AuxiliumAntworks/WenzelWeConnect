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
$database = 'weconnect_offer_scope_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    $pdo->exec("CREATE TABLE customers (id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers (id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL,FOREIGN KEY(customer_id) REFERENCES customers(id)) ENGINE=InnoDB");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    // Additional legacy list columns. No production data or schemas are used.
    $pdo->exec("ALTER TABLE offers ADD project_name VARCHAR(100), ADD offer_date DATE, ADD valid_until DATE, ADD created_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD spot_dispatcher_user_id INT, ADD offer_company_id INT");
    $pdo->exec("ALTER TABLE customers ADD main_customer_number VARCHAR(30)");
    $pdo->exec("ALTER TABLE users ADD name VARCHAR(100), ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE offer_companies (id INT PRIMARY KEY,name VARCHAR(100),number_prefix VARCHAR(10))");
    $pdo->exec("INSERT INTO offer_companies VALUES (1,'Visible company','VC'),(2,'Foreign company','FC'),(3,'Hidden company','HC')");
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
    $pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,hidden_at,tenant_id) VALUES (1,1,'OWN-CREATOR','By creator','draft',NULL,$w),(2,1,'OWN-SALES','By sales','draft',NULL,$w),(3,1,'OTHER','Other 100%','draft',NULL,$w),(4,2,'FOREIGN','Foreign','draft',NULL,$g),(5,3,'UNASSIGNED','None','draft',NULL,NULL),(6,1,'HIDDEN','Hidden','draft',NOW(),$w)");
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES ($w,1,1)");
    $pdo->exec("INSERT INTO tenant_offer_assignments VALUES ($w,2,1)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (2,$w,'offers',3)");
    $pdo->exec("UPDATE offers SET offer_company_id=CASE WHEN id IN (1,2) THEN 1 WHEN id=6 THEN 3 ELSE 2 END, spot_dispatcher_user_id=CASE WHEN id IN (1,2) THEN 1 ELSE 3 END");
    $pdo->exec("UPDATE users SET name=CASE WHEN id=1 THEN 'Visible person' ELSE 'Private person' END, email='synthetic@example.invalid'");
    $listService=new App\Services\OfferListPageService();
    $list=static function(array $query=[]) use($listService,$pdo,$w): array {
        $pdo->exec('SET TRANSACTION READ ONLY');
        $pdo->beginTransaction();
        try { $result=$listService->data($pdo,$query,1,[],$w); $pdo->commit(); return $result; }
        catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
    };
    $listIds=static fn(array $query=[])=>array_map('intval',array_column($list($query)['offers'],'id'));
    repairAssert($listIds()===[2,1] && $list()['total']===2,'Existing list must enforce own scope/count');
    repairAssert(array_column($list()['offerCompanies'],'name')===['Visible company'],'Company filter leaked inaccessible offers');
    repairAssert(array_keys($list()['personFilterOptions']['dispatcher'])===['user:1'],'Person filter leaked inaccessible offers');
    repairAssert($list(['q'=>'FOREIGN'])['total']===0 && $list(['offer_company_id'=>2])['total']===0,'Search/company filter escaped scope');
    repairAssert($list(['dispatcher_id'=>'user:3'])['total']===0 && $list(['status'=>'sent'])['total']===0,'Person/status filter escaped scope');
    repairAssert(!array_key_exists('tenant_id',$list()['offers'][0]),'Scoped list projection became unbounded');
    $reader=new App\Tenancy\TenantOfferReader($pdo);$object=new App\Tenancy\OfferObjectPermission($pdo);$settings=new App\Tenancy\OfferScopeSettings($pdo);
    $ids=static fn()=>array_map('intval',array_column($reader->page(1,$w)['rows'],'id'));
    repairAssert($ids()===[1,2],'Own scope must include creator OR assigned sales only');
    repairAssert($reader->find(1,$w,3)===null && $reader->find(1,$w,4)===null && $reader->find(1,$w,5)===null,'Direct object leak');
    foreach([1,2] as $id)repairAssert($object->permits(1,$w,$id,'action.offers.edit'),'Own write denied');
    repairAssert(!$object->permits(1,$w,3,'action.offers.edit'),'Other write allowed in own mode');
    $settings->save(2,$w,1,'all_read');
    repairAssert($listIds()===[3,2,1] && $listIds(['scope'=>'mine'])===[2,1],'All-read and explicit mine list disagree');
    repairAssert($list(['q'=>'OTHER'])['total']===1,'Visible other offer missing from search');
    repairAssert($ids()===[1,2,3],'Other offers not readable');
    repairAssert($object->permits(1,$w,3,'action.offers.view')&&!$object->permits(1,$w,3,'action.offers.edit')&&!$object->permits(1,$w,3,'action.offers.internal.send'),'All-read expanded writes');
    repairAssert($object->permits(1,$w,1,'action.offers.edit'),'All-read blocked own edit');
    repairAssert(count($reader->page(1,$w,'%')['rows'])===1,'Search wildcard was not escaped');
    try{$settings->save(2,$w,1,'all_write');throw new LogicException('Stale scope accepted');}catch(App\Tenancy\PermissionConflict){}
    $settings->save(2,$w,2,'all_write');
    repairAssert($listIds()===[3,2,1],'All-write listing differs from authorized objects');
    repairAssert($object->permits(1,$w,3,'action.offers.edit'),'All-write denied other edit');
    repairAssert(!$object->permits(1,$w,3,'action.offers.pdf.send'),'Scope bypassed missing action');
    repairAssert(!$object->permits(1,$w,4,'action.offers.view'),'Cross-tenant object allowed');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES (1,$w,'offers','action.offers.view',0)");
    repairAssert($ids()===[] && $reader->find(1,$w,1)===null,'Personal deny bypassed by listing');
    repairAssert($list()['total']===0 && $list()['offerCompanies']===[] && $list()['personFilterOptions']['dispatcher']===[],'Personal denial leaked list/filter metadata');
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1");
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES (1,$w,'offers',1)");
    repairAssert($ids()===[],'Insufficient data tier allowed list');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1");
    $settings->save(2,$w,3,'own');
    $pdo->exec("DELETE FROM tenant_offer_assignments WHERE offer_id=2");
    repairAssert($ids()===[1],'Assignment revocation not immediate');
    $pdo->exec("DELETE FROM tenant_offer_creators WHERE offer_id=1");repairAssert($ids()===[],'Creator mapping removal ignored');
    $settings->save(2,$w,4,'all_read');
    foreach([
        ["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w","UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=$w","UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=$w"]
    ] as [$off,$on]){$pdo->exec($off);repairAssert($ids()===[],'Revocation bypassed by read query');$pdo->exec($on);}
    // Additional viewer scope expands reading only, never writing to other offers.
    $settings->save(2,$w,5,'own');$pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES ($w,2,'all_read',1)");
    repairAssert($ids()===[1,2,3]&&!$object->permits(1,$w,3,'action.offers.edit'),'Multiple role scopes combined incorrectly');
    $deny=static function(callable $f){try{$f();}catch(DomainException){return;}throw new LogicException('Unauthorized settings change');};
    $deny(fn()=>$settings->save(1,$w,6,'all_write'));
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (1,$w,'offers',3)");$deny(fn()=>$settings->save(1,$w,6,'all_write'));
    $deny(fn()=>$settings->save(2,$g,1,'all_write'));
    $pdo->exec("CREATE TRIGGER reject_scope_audit BEFORE INSERT ON tenant_offer_scope_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try{$settings->save(2,$w,6,'all_write');throw new LogicException('Audit failure ignored');}catch(PDOException $e){repairAssert($e->getCode()==='45000','Unexpected error');}
    repairAssert($settings->load(2,$w)['role']['scope_mode']==='own','Audit failed to roll back');$pdo->exec('DROP TRIGGER reject_scope_audit');
    try{$pdo->exec("UPDATE offers SET customer_id=2 WHERE id=1");throw new LogicException('Cross-tenant customer accepted');}catch(PDOException){}
    try{$pdo->exec("INSERT INTO tenant_offer_assignments VALUES ($w,4,1)");throw new LogicException('Cross-tenant assignment accepted');}catch(PDOException){}
    for($i=10;$i<65;$i++)$pdo->exec("INSERT INTO offers (id,customer_id,offer_number,title,status,tenant_id) VALUES ($i,1,'PAGE-$i','Page','draft',$w)");
    $first=$reader->page(1,$w);$next=$reader->page(1,$w,'',$first['next']);
    repairAssert(count($first['rows'])===50 && $first['more'] && count($next['rows'])===8 && !$next['more'],'Pagination leaked or skipped records');
    repairAssert(count(array_unique(array_column(array_merge($first['rows'],$next['rows']),'id')))===58,'Pagination duplicate');
    echo "PASS: creator OR assignment, all three modes, action/data gates, foreign/null/hidden objects, scoped search/pagination, live revocation, multiple roles, self-change, stale settings and atomic audit\n";
}finally{$pdo->exec('DROP DATABASE `'.$database.'`');}
