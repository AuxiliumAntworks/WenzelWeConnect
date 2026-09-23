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
    foreach(range(1,6) as $itemOffer) {
        $pdo->exec("INSERT INTO offer_items VALUES ($itemOffer,$itemOffer,'position','Detail-$itemOffer','Description',2.5,'Stk.',10,0,20,25,0,10,4,'private calculation')");
    }
    foreach(range(1,6) as $blockOffer) {
        $pdo->exec("INSERT INTO offer_block_instances VALUES ($blockOffer,$blockOffer,'Block-$blockOffer',10,10,1,'private calculation')");
        $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES ($blockOffer,$blockOffer,$blockOffer,'Route-$blockOffer','From','To',2,2,10,20,10,'private note')");
    }
    $pdo->exec("INSERT INTO offer_block_instances VALUES (7,1,'Disabled',0,0,0,'private'),(8,1,'First in document',20,1,1,'private')");
    $pdo->exec("INSERT INTO offer_freight_tariff_lines VALUES (7,1,7,'Disabled block','From','To',1,1,99,99,0,'private'),(8,1,4,'Cross-offer block','From','To',1,1,99,99,0,'private'),(9,1,NULL,'Standalone','From','To',1,1,30,30,20,'private')");
    $pdo->exec("INSERT INTO leads VALUES (1,1,1,'offer_comment','comment','Own comment',NOW(),1,NULL),(2,2,1,'offer_comment','comment','Assigned comment',NOW(),1,NULL),(3,3,1,'offer_comment','comment','Other comment',NOW(),1,NULL),(4,4,2,'offer_comment','comment','Foreign comment',NOW(),1,NULL),(5,1,2,'offer_comment','comment','Wrong customer',NOW(),1,NULL),(6,1,1,'manual','comment','General lead',NOW(),1,NULL),(7,1,1,'offer_comment','comment','Deleted',NOW(),1,NOW()),(8,1,1,'offer_comment','task','Other type',NOW(),1,NULL)");
    $commentReader=new App\Tenancy\TenantOfferCommentReader($pdo);
    $comments=static fn(int $id)=>$commentReader->read(1,$w,$id);
    repairAssert(!$comments(1)['allowed'] && $comments(1)['rows']===[],'Missing comments right granted access');
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.comments.view',1)");
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    try {
        repairAssert(array_column($comments(1)['rows'],'text')===['Own comment'],'Comment source/customer/type/deletion filter failed');
        repairAssert($comments(2)['rows'][0]['text']==='Assigned comment','Assigned comments missing');
        repairAssert($comments(3)['rows']===[] && $comments(4)['rows']===[],'Foreign comment scope bypassed');
    } finally {$pdo->rollBack();}
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES (1,$w,'offers','action.offers.comments.view',0)");
    repairAssert(!$comments(1)['allowed'] && $comments(1)['rows']===[],'Personal comment denial bypassed');
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1");
    $detailReader=new App\Tenancy\TenantOfferDetailReader($pdo);
    $detail=static fn(int $id)=>$detailReader->find(1,$w,$id);
    $pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
    try {
        repairAssert($detail(1)['items'][0]['title']==='Detail-1' && $detail(2)['items'][0]['title']==='Detail-2','Own detail items missing');
        repairAssert(array_column($detail(1)['blocks'],'title')===['First in document','Block-1'],'Disabled block or incorrect document ordering');
        repairAssert(array_column($detail(1)['freight'],'route_label')===['Route-1','Standalone'],'Foreign/disabled freight association leaked');
        repairAssert(!isset($detail(1)['blocks'][0]['data_json']) && !isset($detail(1)['freight'][0]['note']),'Internal block/freight data leaked');
        foreach([3,4,5,6,999] as $forbidden) { repairAssert($detail($forbidden)===null,'Detail leaked forbidden object'); }
        repairAssert(!isset($detail(1)['items'][0]['unit_cost']) && !isset($detail(1)['items'][0]['calculation_json']),'Internal calculation leaked');
    } finally { $pdo->rollBack(); }
    $reader=new App\Tenancy\TenantOfferReader($pdo);$object=new App\Tenancy\OfferObjectPermission($pdo);$settings=new App\Tenancy\OfferScopeSettings($pdo);
    $ids=static fn()=>array_map('intval',array_column($reader->page(1,$w)['rows'],'id'));
    repairAssert($ids()===[1,2],'Own scope must include creator OR assigned sales only');
    repairAssert($reader->find(1,$w,3)===null && $reader->find(1,$w,4)===null && $reader->find(1,$w,5)===null,'Direct object leak');
    foreach([1,2] as $id)repairAssert($object->permits(1,$w,$id,'action.offers.edit'),'Own write denied');
    repairAssert(!$object->permits(1,$w,3,'action.offers.edit'),'Other write allowed in own mode');
    $settings->save(2,$w,1,'all_read');
    repairAssert($comments(3)['rows'][0]['text']==='Other comment','All-read comments missing');
    repairAssert($detail(3)['items'][0]['title']==='Detail-3' && $detail(3)['freight'][0]['route_label']==='Route-3' && $detail(4)===null,'All-read detail scope incorrect');
    repairAssert($listIds()===[3,2,1] && $listIds(['scope'=>'mine'])===[2,1],'All-read and explicit mine list disagree');
    repairAssert($list(['q'=>'OTHER'])['total']===1,'Visible other offer missing from search');
    repairAssert($ids()===[1,2,3],'Other offers not readable');
    repairAssert($object->permits(1,$w,3,'action.offers.view')&&!$object->permits(1,$w,3,'action.offers.edit')&&!$object->permits(1,$w,3,'action.offers.internal.send'),'All-read expanded writes');
    repairAssert($object->permits(1,$w,1,'action.offers.edit'),'All-read blocked own edit');
    repairAssert(count($reader->page(1,$w,'%')['rows'])===1,'Search wildcard was not escaped');
    try{$settings->save(2,$w,1,'all_write');throw new LogicException('Stale scope accepted');}catch(App\Tenancy\PermissionConflict){}
    $settings->save(2,$w,2,'all_write');
    repairAssert($detail(3)['items'][0]['title']==='Detail-3','All-write detail scope incorrect');
    repairAssert($listIds()===[3,2,1],'All-write listing differs from authorized objects');
    repairAssert($object->permits(1,$w,3,'action.offers.edit'),'All-write denied other edit');
    repairAssert(!$object->permits(1,$w,3,'action.offers.pdf.send'),'Scope bypassed missing action');
    repairAssert(!$object->permits(1,$w,4,'action.offers.view'),'Cross-tenant object allowed');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES (1,$w,'offers','action.offers.view',0)");
    repairAssert($ids()===[] && $reader->find(1,$w,1)===null,'Personal deny bypassed by listing');
    repairAssert($detail(1)===null && !$comments(1)['allowed'],'Personal view denial bypassed by detail/comments');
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
    ] as [$off,$on]){$pdo->exec($off);repairAssert($ids()===[] && $detail(1)===null && $comments(1)['rows']===[],'Revocation bypassed by read query');$pdo->exec($on);}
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
    for($i=10;$i<65;$i++)$pdo->exec("INSERT INTO leads VALUES ($i,1,1,'offer_comment','comment','Comment-$i','2026-09-21 10:00:00',1,NULL)");
    repairAssert(count($comments(1)['rows'])===50 && $comments(1)['more'],'Comment list limit incorrect');
    $admin=new App\Tenancy\OfferActionAdministration($pdo);
    $p=$admin->load(2,$w,'user',1);$original=$p['decisions'];$changed=$original;$changed['comments.view']='deny';
    $admin->save(2,$w,'user',1,$p['version'],$changed);
    repairAssert(!$comments(1)['allowed'],'Saved personal action denial not effective');
    try{$admin->save(2,$w,'user',1,$p['version'],$original);throw new LogicException('Stale action matrix accepted');}catch(App\Tenancy\PermissionConflict){}
    $p=$admin->load(2,$w,'user',1);$admin->save(2,$w,'user',1,$p['version'],$original);
    repairAssert($comments(1)['allowed'],'Inheritance did not restore role permission');
    $p=$admin->load(2,$w,'role',1);$original=$p['decisions'];$changed=$original;$changed['comments.view']='deny';
    $admin->save(2,$w,'role',1,$p['version'],$changed);repairAssert(!$comments(1)['allowed'],'Saved role denial not effective');
    $p=$admin->load(2,$w,'role',1);$admin->save(2,$w,'role',1,$p['version'],$original);
    $self=$admin->load(2,$w,'user',2);$deny(fn()=>$admin->save(2,$w,'user',2,$self['version'],$self['decisions']));
    $self=$admin->load(1,$w,'role',1);$deny(fn()=>$admin->save(1,$w,'role',1,$self['version'],$self['decisions']));
    $deny(fn()=>$admin->load(2,$g,'role',3));
    $p=$admin->load(2,$w,'role',1);
    $pdo->exec("CREATE TRIGGER reject_action_audit BEFORE INSERT ON tenant_action_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try{$admin->save(2,$w,'role',1,$p['version'],$changed);throw new LogicException('Action audit failure ignored');}catch(PDOException $e){repairAssert($e->getCode()==='45000','Unexpected error');}
    repairAssert($admin->load(2,$w,'role',1)['decisions']===$original,'Action audit did not roll back grants');
    $pdo->exec('DROP TRIGGER reject_action_audit');
    echo "PASS: creator OR assignment, all three modes, action/data gates, foreign/null/hidden objects, scoped search/pagination, live revocation, multiple roles, self-change, stale settings and atomic audit\n";
}finally{$pdo->exec('DROP DATABASE `'.$database.'`');}
