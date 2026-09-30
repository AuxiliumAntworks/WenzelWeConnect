<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){ $file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});
use App\Services\{WorkspaceEntityService,WorkspacePinService};
use App\Database\MigrationRunner;
function check(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership');
check(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
check(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Isolated socket-only server');
$db='weconnect_workspace_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
 $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),main_customer_number VARCHAR(30),city VARCHAR(50),email VARCHAR(100),phone VARCHAR(40))");
 $pdo->exec("CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,offer_number VARCHAR(40),title VARCHAR(100),project_name VARCHAR(100),status VARCHAR(40),hidden_at DATETIME NULL,approval_status VARCHAR(30))");
 foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-action-permissions.sql','tenant-offer-ownership.sql','tenant-offer-scopes.sql','tenant-action-administration.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
 foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/299_user_preferences.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT PRIMARY KEY,is_ready TINYINT)");
 $pdo->exec("CREATE TABLE customer_tenant_relations(customer_id INT,tenant_id INT,status VARCHAR(30))");
 $pdo->exec("CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(100),last_name VARCHAR(100),email VARCHAR(100),phone VARCHAR(50),mobile VARCHAR(50),status VARCHAR(30))");
 $pdo->exec("CREATE TABLE customer_addresses(id INT PRIMARY KEY,customer_id INT)");
 $pdo->exec("CREATE TABLE leads(id INT PRIMARY KEY,tenant_id INT,customer_id INT,customer_contact_id INT NULL,customer_address_id INT NULL,offer_id INT NULL,tender_id INT NULL,subject VARCHAR(100),status_code VARCHAR(30),responsible_user_id INT,start_at DATETIME,follow_up_at DATETIME,completed_at DATETIME,deleted_at DATETIME,updated_at DATETIME)");
 $pdo->exec("CREATE TABLE lead_statuses(code VARCHAR(40),is_closed TINYINT); INSERT INTO lead_statuses VALUES ('open',0),('completed',1),('custom_closed',1)");
 $pdo->exec("CREATE TABLE tenders(id INT PRIMARY KEY,tenant_id INT,customer_id INT,title VARCHAR(100),status_code VARCHAR(30),owner_user_id INT,processor_contact_id INT,sales_contact_id INT,submission_deadline DATETIME)");
 $pdo->exec("CREATE TABLE tender_statuses(code VARCHAR(40),is_final TINYINT,is_active TINYINT); INSERT INTO tender_statuses VALUES ('open',0,1),('submitted',1,1),('nicht_angeboten',1,0)");
 $pdo->exec("CREATE TABLE offer_statuses(status_key VARCHAR(40),is_final TINYINT,is_active TINYINT); INSERT INTO offer_statuses VALUES ('approval_pending',0,1),('accepted',1,1),('custom_closed',1,0)");
 $pdo->exec("CREATE TABLE offer_approvals(id INT PRIMARY KEY,offer_id INT,status VARCHAR(20),approver_contact_id INT)");
 $pdo->exec("INSERT INTO customers VALUES(1,'Muster Logistik','MUS','Graz','office@example.test','123',1),(2,'Fremd GmbH','FR','Wien','other@example.test','456',2)");
 $pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,1,'active'),(2,2,'active')");
 $pdo->exec("INSERT INTO customer_contacts VALUES(1,1,'Anna','Muster','anna@example.test','1234','9876','active'),(2,2,'Fremd','Kontakt','foreign@example.test','4567','','active'),(3,1,'Archiv','Muster','','','','archived')");
 $pdo->exec("INSERT INTO offers(id,customer_id,offer_number,title,project_name,status,hidden_at,approval_status,tenant_id) VALUES(1,1,'A-100','Transport','Projekt A','approval_pending',NULL,'requested',1),(2,2,'A-200','Fremd','Projekt B','draft',NULL,'not_requested',2),(3,1,'A-300','Papierkorb','','draft','2026-09-20',NULL,1),(4,1,'A-400','Nicht zugeordnet','','draft',NULL,NULL,1)");
 $pdo->exec("INSERT INTO offer_approvals VALUES(1,1,'pending',7)");
 $pdo->exec("INSERT INTO leads(id,tenant_id,customer_id,subject,status_code,responsible_user_id,start_at,follow_up_at) VALUES(1,1,1,'Heute telefonieren','open',1,'2026-09-22 14:00',NULL),(2,1,1,'Überfällig','open',1,NULL,'2026-09-21 10:00'),(3,1,1,'Morgen','open',1,NULL,'2026-09-23 00:00'),(4,1,1,'Kollege','open',2,NULL,'2026-09-22 08:00'),(5,1,1,'Erledigt','custom_closed',1,NULL,'2026-09-20'),(6,2,2,'Anderer Mandant','open',1,NULL,'2026-09-22'),(7,1,1,'Gelöscht','open',1,NULL,'2026-09-22')");
 $pdo->exec("UPDATE leads SET deleted_at='2026-09-21' WHERE id=7");
 $pdo->exec("INSERT INTO tenders VALUES(1,1,1,'Heute abgeben','open',1,NULL,NULL,'2026-09-22 23:59'),(2,1,1,'Schon abgegeben','submitted',1,NULL,NULL,'2026-09-22'),(3,2,2,'Fremd abgeben','open',2,NULL,NULL,'2026-09-22')");
 $pdo->exec("UPDATE app_tenants SET access_enabled=1; INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1); INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,1,'active'),(1,2,'active'),(2,1,'active')");
 $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,1,'reader','Reader'); INSERT INTO tenant_user_roles VALUES(1,1,1)");
 foreach(['offers','leads','tenders'] as $scope)$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'$scope',1); INSERT INTO tenant_role_permissions VALUES(1,1,'$scope',2)");
 $pdo->exec("INSERT INTO tenant_action_policies VALUES(1,'offers',1); INSERT INTO tenant_role_action_permissions VALUES(1,1,'offers','action.offers.view',1); INSERT INTO tenant_role_offer_scopes VALUES(1,1,'own',1)");
 $pdo->exec("INSERT INTO tenant_offer_creators(tenant_id,offer_id,user_id) VALUES(1,1,1)");
 $grants=['customers.view'=>true,'offers.view'=>true,'tenders.view'=>true];$user=['id'=>1,'wenzel_contact_id'=>7];
 $legacy=new WorkspaceEntityService($pdo,$user,null,$grants);$tenant=new WorkspaceEntityService($pdo,$user,1,$grants);$now=new DateTimeImmutable('2026-09-22 12:00',new DateTimeZone('Europe/Vienna'));
 $pdo->exec("CREATE TABLE spot_price_requests(id INT PRIMARY KEY,customer_id INT NULL,offer_id INT NULL,title VARCHAR(100),status_code VARCHAR(30)); INSERT INTO spot_price_requests VALUES(19,NULL,NULL,'FTL Tagespreis','submitted')");
 $requestPin=[['type'=>'price_request','id'=>19]];
 $requestPins=new WorkspacePinService($pdo,2,0);
 $requestPins->save($requestPin,WorkspacePinService::revision([]));
 check((new WorkspacePinService($pdo,2,0))->read()===$requestPin,'Price request pin survives a new service instance');
 check($legacy->rows('price_request',id:19)[0]['url']==='/system/offers/price-requests/show?id=19','Price request pin resolves without customer or offer');
 check($tenant->rows('price_request',id:19)===[],'Legacy price requests cannot cross tenant boundary');
 $pdo->exec('DELETE FROM spot_price_requests WHERE id=19');
 check($legacy->rows('price_request',id:19)===[],'Deleted price request pin no longer resolves');
 check(count($legacy->rows('contact','Anna Muster'))===1,'Multi-token contact name');
 check(count($legacy->rows('contact','9876'))===1,'Mobile contact search');
 check(count($legacy->rows('contact','@example.test'))===2,'Email search and archived exclusion');
 check($legacy->rows('contact','%_')===[],'LIKE wildcards are literal');
 check(count($legacy->rows('offer','Projekt Transport'))===1,'Offer project search');
 check($legacy->rows('offer',id:3)===[],'Hidden offer exclusion');
 check(count($tenant->rows('offer'))===1,'Own offer scope and foreign tenant exclusion');
 check(count($tenant->rows('contact'))===1,'Contacts restricted to tenant relationship');
 check($tenant->rows('tender',id:3)===[],'Tender tenant boundary');
 check(str_contains($tenant->rows('tender',id:1)[0]['url'],'tenant=1#customer-tab-offers'),'Tenant-safe tender destination');
 check(array_column($tenant->rows('lead',today:true,now:$now),'id')===[2,1],'Overdue then today, excluding future, closed, colleague, foreign, deleted');
 check(array_column($legacy->rows('offer',today:true,now:$now),'id')===[1],'Only personal pending approvals');
 check($tenant->rows('offer',today:true,now:$now)===[],'Unreleased tenant approvals stay disabled');
 check(array_column($tenant->rows('tender',today:true,now:$now),'id')===[1],'Personal open tender deadline');
 // Configured completion flags are authoritative, including inactive/custom statuses.
 foreach ([$legacy,$tenant] as $workspace) {
     $pdo->exec("UPDATE tenders SET status_code='nicht_angeboten' WHERE id=1");
     check($workspace->rows('tender',today:true,now:$now)===[],'Not offered is complete even when its status is inactive');
     check(count($workspace->rows('tender',id:1))===1,'Completed tenders remain searchable and pinnable');
     $pdo->exec("UPDATE tender_statuses SET is_final=0 WHERE code='nicht_angeboten'");
     check(array_column($workspace->rows('tender',today:true,now:$now),'id')===[1],'Custom tender completion flag changes apply immediately');
     $pdo->exec("UPDATE tender_statuses SET is_final=1 WHERE code='nicht_angeboten'; UPDATE tenders SET status_code='open' WHERE id=1");
     $pdo->exec("UPDATE tender_statuses SET is_final=0 WHERE code='submitted'");
     check(array_column($workspace->rows('tender',today:true,now:$now),'id')===[2,1],'Standard tender codes also follow configuration');
     $pdo->exec("UPDATE tender_statuses SET is_final=1 WHERE code='submitted'");
 }
 foreach (['custom_closed','accepted'] as $status) {
     $pdo->prepare('UPDATE offers SET status=? WHERE id=1')->execute([$status]);
     check($legacy->rows('offer',today:true,now:$now)===[],'Completed offer excludes stale pending approval: '.$status);
     check(count($legacy->rows('offer',id:1))===1,'Completed offers remain searchable');
     $pdo->prepare('UPDATE offer_statuses SET is_final=0 WHERE status_key=?')->execute([$status]);
     check(array_column($legacy->rows('offer',today:true,now:$now),'id')===[1],'Offer completion configuration is authoritative: '.$status);
     $pdo->prepare('UPDATE offer_statuses SET is_final=1 WHERE status_key=?')->execute([$status]);
 }
 $pdo->exec("UPDATE offers SET status='approval_pending' WHERE id=1");
 $pdo->exec("UPDATE leads SET status_code='completed' WHERE id=1");
 check(array_column($tenant->rows('lead',today:true,now:$now),'id')===[2],'Configured standard lead completion');
 $pdo->exec("UPDATE lead_statuses SET is_closed=0 WHERE code='completed'");
 check(array_column($tenant->rows('lead',today:true,now:$now),'id')===[2,1],'Lead standard code follows configuration');
 $pdo->exec("UPDATE leads SET completed_at='2026-09-22 10:00' WHERE id=1");
 check(array_column($tenant->rows('lead',today:true,now:$now),'id')===[2],'Explicit completion still excludes leads');
 $pdo->exec("UPDATE leads SET status_code='open',completed_at=NULL WHERE id=1; UPDATE lead_statuses SET is_closed=1 WHERE code='completed'");
 foreach(array_keys(WorkspaceEntityService::TYPES) as $type)check((new WorkspaceEntityService($pdo,$user,1,[]))->rows($type)===[],'Module permission '.$type);
 $pins=new WorkspacePinService($pdo,1,1);$empty=WorkspacePinService::revision([]);$items=[['type'=>'lead','id'=>1],['type'=>'contact','id'=>1]];
 $pins->save($items,$empty);check($pins->read()===$items,'Persistent reference ordering');
 check((new WorkspacePinService($pdo,2,1))->read()===[],'User isolation');check((new WorkspacePinService($pdo,1,2))->read()===[],'Tenant isolation');check((new WorkspacePinService($pdo,1,0))->read()===[],'Legacy isolation');
 try{$pins->save([],$empty);throw new LogicException('Conflict not detected');}catch(RuntimeException $e){check($e->getCode()===409,'Concurrent revision conflict');}
 check($pins->read()===$items,'Conflict does not overwrite');
 check(WorkspacePinService::validate([$items[0],$items[0]])===[$items[0]],'Deduplicate pins');
 foreach([[['type'=>'evil','id'=>1]],[['type'=>'offer','id'=>-1]],[['type'=>'offer','id'=>'1']],array_fill(0,51,$items[0])] as $invalid){try{WorkspacePinService::validate($invalid);throw new LogicException('Invalid pins accepted');}catch(InvalidArgumentException){}}
 $pdo->exec("UPDATE leads SET updated_at='2026-09-21 12:00'; UPDATE leads SET updated_at='2026-09-22 14:00' WHERE id IN (1,2); UPDATE leads SET updated_at='2026-09-23 12:00' WHERE id IN (5,6,7)");
 check(array_column($tenant->rows('lead',currentLeads:true),'id')===[2,1,4],'Current leads: three newest updated, deterministic tie, closed/deleted/foreign excluded');
 $pdo->exec("UPDATE leads SET completed_at='2026-09-22 15:00' WHERE id=2");
 check(array_column($tenant->rows('lead',currentLeads:true),'id')===[1,4,3],'Completion timestamp excludes lead even with open status');
 check((new WorkspaceEntityService($pdo,$user,1,[]))->rows('lead',currentLeads:true)===[],'Current leads require module permission');
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=1");
 foreach(array_keys(WorkspaceEntityService::TYPES) as $type)check($tenant->rows($type)===[],'Revoked membership '.$type);
 check($tenant->rows('lead',currentLeads:true)===[],'Current leads recheck revoked membership');
 echo "workspace MariaDB tests passed\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
