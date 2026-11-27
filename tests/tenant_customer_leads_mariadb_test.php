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
$runtime = getenv('WECONNECT_LEAD_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(str_starts_with($runtime, '/private/tmp/weconnect-mariadb-'.$uid), 'Unexpected local runtime');
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_customer_leads_test_'.bin2hex(random_bytes(6));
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

    $pdo->exec("CREATE TABLE tenders(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED NOT NULL,title VARCHAR(255),status_code VARCHAR(40),submission_deadline DATETIME,portal_password_encrypted TEXT)");
    $pdo->exec("INSERT INTO tenders VALUES(1,1,'Wenzel tender','draft',NULL,'secret-marker'),(2,2,'Foreign tender','draft',NULL,'foreign-secret'),(3,3,'Unassigned','draft',NULL,NULL)");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-tender-ownership.sql')) as $sql)$pdo->exec($sql);
    repairAssert((int)$pdo->query('SELECT tenant_id FROM tenders WHERE id=1')->fetchColumn()===$w,'Verified Wenzel backfill missing');
    repairAssert($pdo->query('SELECT tenant_id FROM tenders WHERE id=2')->fetchColumn()===null,'Foreign customer assigned to Wenzel');
    $pdo->exec("UPDATE tenders SET tenant_id=$g WHERE id=2");
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)');
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec('DROP TABLE leads');
    $pdo->exec('CREATE TABLE leads(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,customer_contact_id INT UNSIGNED,customer_address_id INT UNSIGNED,offer_id INT UNSIGNED,tender_id BIGINT UNSIGNED,subject VARCHAR(255),status_code VARCHAR(40),lead_type_code VARCHAR(40),start_at DATETIME,end_at DATETIME,follow_up_at DATETIME,completed_at DATETIME,location VARCHAR(255),result_text TEXT,created_at DATETIME,deleted_at DATETIME,description TEXT)');
    $pdo->exec('CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT)');
    $pdo->exec('CREATE TABLE customer_addresses(id INT PRIMARY KEY,customer_id INT)');
    $pdo->exec('INSERT INTO customer_contacts VALUES(1,1),(2,2)');$pdo->exec('INSERT INTO customer_addresses VALUES(1,1),(2,2)');
    $pdo->exec("INSERT INTO leads(id,customer_id,subject,status_code,lead_type_code,created_at,description) VALUES(1,1,'Own','open','note',NOW(),'private-marker'),(2,1,'Owned offer','open','note',NOW(),NULL),(3,1,'Other offer','open','note',NOW(),NULL),(4,1,'Foreign offer','open','note',NOW(),NULL),(5,1,'Tender','open','note',NOW(),NULL),(6,1,'Foreign contact','open','note',NOW(),NULL),(7,1,'Deleted','open','note',NOW(),NULL),(8,2,'Foreign customer','open','note',NOW(),NULL),(9,3,'Unassigned','open','note',NOW(),NULL),(10,1,'Hidden offer','open','note',NOW(),NULL),(11,1,'Foreign address','open','note',NOW(),NULL)");
    $pdo->exec('UPDATE leads SET offer_id=CASE id WHEN 2 THEN 1 WHEN 3 THEN 3 WHEN 4 THEN 4 WHEN 10 THEN 6 ELSE NULL END');
    $pdo->exec('UPDATE leads SET tender_id=1 WHERE id=5');$pdo->exec('UPDATE leads SET customer_contact_id=2 WHERE id=6');$pdo->exec('UPDATE leads SET customer_address_id=2 WHERE id=11');$pdo->exec('UPDATE leads SET deleted_at=NOW() WHERE id=7');
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-lead-ownership.sql')) as $sql)$pdo->exec($sql);
    repairAssert($pdo->query('SELECT tenant_id FROM leads WHERE id=8')->fetchColumn()===null,'Foreign lead backfilled');
    $detail=new App\Tenancy\TenantLeadReader($pdo);
    repairAssert($detail->find(1,$w,1)===null,'Implicit direct lead access');
    $reader=new App\Tenancy\TenantCustomerLeads($pdo);
    repairAssert($reader->page(1,$w,1)===['count'=>0,'rows'=>[]],'Implicit lead access');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'leads',1)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'leads',2)");
    $page=$reader->page(1,$w,1);repairAssert($page['count']===6,'Own leads must remain visible independently of linked rights');
    repairAssert(!str_contains(json_encode($page),'private-marker'),'Description leaked');
    repairAssert($detail->find(1,$w,1)['description']==='private-marker','Authorized description missing');
    repairAssert($detail->find(1,$w,2)!==null,'Readable offer-linked lead missing');
    foreach([6,7,8,9,11,999] as $deniedId)repairAssert($detail->find(1,$w,$deniedId)===null,'Direct lead boundary failed: '.$deniedId);
    repairAssert($detail->find(1,$g,1)===null,'Foreign tenant direct access');
    foreach ([3,4,10] as $id) repairAssert($detail->find(1,$w,$id)['offer_id']===null,'Unreadable/foreign/hidden offer ID leaked');
    repairAssert((int)$detail->find(1,$w,2)['offer_id']===1,'Readable offer reference removed');
    repairAssert($detail->find(1,$w,5)['tender_id']===null,'Unreadable tender ID leaked');


    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders',2)");repairAssert($reader->page(1,$w,1)['count']===6,'Tender grant must not change own lead count');
    $pdo->exec("UPDATE tenant_role_offer_scopes SET scope_mode='all_read' WHERE tenant_id=$w");repairAssert($reader->page(1,$w,1)['count']===6,'Offer grant must not change own lead count');repairAssert($detail->find(1,$w,3)!==null,'Expanded offer scope not applied to lead detail');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");repairAssert($reader->page(1,$w,1)['count']===6,'Offer deny must retain own lead');repairAssert($detail->find(1,$w,2)['offer_id']===null,'Denied offer ID leaked');$pdo->exec('DELETE FROM tenant_user_action_overrides');
    repairAssert((int)$detail->find(1,$w,5)['tender_id']===1,'Readable tender reference removed');
    foreach([0,1] as $level){$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',$level)");repairAssert($reader->page(1,$w,1)===['count'=>0,'rows'=>[]],'Lead override/info leaked');repairAssert($detail->find(1,$w,1)===null,'Direct lead override/info leaked');$pdo->exec('DELETE FROM tenant_user_permission_overrides');}
    $insert=$pdo->prepare("INSERT INTO leads(id,customer_id,subject,status_code,lead_type_code,created_at,tenant_id) VALUES(?,1,'Synthetic','open','note',NOW(),?)");for($i=20;$i<130;$i++)$insert->execute([$i,$w]);
    $page=$reader->page(1,$w,1);repairAssert($page['count']===116&&count($page['rows'])===100,'Limit/count mismatch');
    $list=$detail->page(1,$w);
    repairAssert($list['count']===116&&count($list['rows'])===50&&$list['more'],'Lead list total/page size mismatch');
    $second=$detail->page(1,$w,'','',$list['next']);$third=$detail->page(1,$w,'','',$second['next']);
    $ids=array_merge(array_column($list['rows'],'id'),array_column($second['rows'],'id'),array_column($third['rows'],'id'));
    repairAssert(count($ids)===116&&count(array_unique($ids))===116&&!$third['more'],'Lead list cursor duplicated or omitted records');
    repairAssert($detail->page(1,$w,'Foreign')['count']===1,'Own lead subject must remain searchable without foreign record access');
    repairAssert($detail->page(1,$w,'Wenzel Test')['count']===116,'Customer search mismatch');
    repairAssert($detail->page(1,$w,'','completed')['count']===0,'Status filter mismatch');
    $pdo->exec("UPDATE leads SET subject='Literal 100%_!' WHERE id=1");
    repairAssert($detail->page(1,$w,'%_!')['count']===1,'SQL wildcard characters not treated literally');
    repairAssert(!str_contains(json_encode($list),'private-marker'),'Lead list exposed description');
    // The write slice uses the same disposable database and never enables local web roles.
    $pdo->exec("ALTER TABLE leads MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, ADD responsible_user_id INT UNSIGNED, ADD created_by INT UNSIGNED, ADD updated_by INT UNSIGNED, ADD updated_at DATETIME, ADD source VARCHAR(40) NOT NULL DEFAULT 'manual', ADD source_reference VARCHAR(190), ADD UNIQUE KEY(source,source_reference)");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-lead-writes.sql')) as $sql)$pdo->exec($sql);
    $pdo->exec("ALTER TABLE customers ADD city VARCHAR(100), ADD zip VARCHAR(20), ADD uid_number VARCHAR(30), ADD email VARCHAR(100), ADD status VARCHAR(20)");
    $pdo->exec("ALTER TABLE customer_contacts ADD first_name VARCHAR(80),ADD last_name VARCHAR(80),ADD email VARCHAR(100),ADD phone VARCHAR(40),ADD mobile VARCHAR(40),ADD status VARCHAR(20) DEFAULT 'active'");
    $writer=new App\Tenancy\TenantLeadWriter($pdo);
    $mustFail=static function(callable $call,string $message):void {
        try{$call();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict $e){return;}
        throw new RuntimeException($message);
    };
    $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Denied',''), 'Read permission permitted writing');
    repairAssert($writer->customers(1,$w,'')===[],'Write picker exposed to reader');
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1 AND scope_code='leads'");
    repairAssert(array_column($writer->customers(1,$w,'Wenzel'),'id')===[1],'Customer picker isolation failed');
    // Bring this historical fixture to the shared-customer FK used by migration 029.
    $pdo->exec('ALTER TABLE leads DROP FOREIGN KEY fk_lead_tenant_customer, ADD CONSTRAINT fk_lead_shared_customer FOREIGN KEY(customer_id) REFERENCES customers(id)');
    $sharedId=$writer->save(1,$w,0,2,0,'',bin2hex(random_bytes(16)),'Shared customer','');
    repairAssert($writer->context(1,$w,$sharedId)!==null,'Lead on shared customer without private profile cannot be read/edited');
    repairAssert($writer->context(1,$g,$sharedId)===null,'Shared customer exposed another tenant lead');
    $mustFail(fn()=>$writer->save(1,$w,0,99999,0,'',bin2hex(random_bytes(16)),'Missing',''), 'Missing customer writable');
    $mustFail(fn()=>$writer->save(1,$w,0,1,4,'',bin2hex(random_bytes(16)),'Foreign offer',''), 'Foreign offer writable');
    $request=bin2hex(random_bytes(16));
    $newId=$writer->save(1,$w,0,1,1,'',$request,'New enquiry','Plain description');
    repairAssert($writer->save(1,$w,0,1,1,'',$request,'New enquiry','Plain description')===$newId,'Duplicate creation was not idempotent');
    $mustFail(fn()=>$writer->save(1,$w,0,1,1,'',$request,'Changed retry',''), 'Changed retry accepted');
    $newLead=$detail->find(1,$w,$newId);
    repairAssert($newLead['subject']==='New enquiry'&&(int)$newLead['offer_id']===1,'Created lead is not visible through shared filter');
    repairAssert($writer->context(1,$w,1)===null,'Legacy lead became writable');
    $context=$writer->context(1,$w,$newId);
    $mustFail(fn()=>$writer->save(1,$w,$newId,1,0,$context['expected'],bin2hex(random_bytes(16)),'Changed binding',''), 'Offer association changed');
    $editRequest=bin2hex(random_bytes(16));
    $writer->save(1,$w,$newId,1,1,$context['expected'],$editRequest,'Edited','Changed description');
    repairAssert($writer->save(1,$w,$newId,1,1,$context['expected'],$editRequest,'Edited','Changed description')===$newId,'Edit replay failed');
    $mustFail(fn()=>$writer->save(1,$w,$newId,1,1,$context['expected'],bin2hex(random_bytes(16)),'Stale',''), 'Stale version accepted');
    // 16.11.2026: weitere Ansprechpartner im Mandantenformular (Hauptansprechpartner bleibt customer_contact_id).
    $pdo->exec('CREATE TABLE lead_contacts(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED NOT NULL,customer_contact_id INT NOT NULL,sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,created_by INT UNSIGNED NULL,created_at DATETIME NOT NULL,UNIQUE KEY uq(lead_id,customer_contact_id))');
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,first_name,last_name,status) VALUES(31,1,'Weitere','Eins','active'),(32,1,'Weitere','Zwei','active'),(33,1,'Inaktiv','Drei','inactive')");
    $contactWorkflow=static fn(string $primary): array => ['lead_type_code'=>'request','status_code'=>'open','responsible_user_id'=>'1','customer_contact_id'=>$primary];
    $multiId=$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Kontakte','',$contactWorkflow('1'),'',[31,32,1]);
    repairAssert((int)$pdo->query("SELECT customer_contact_id FROM leads WHERE id=$multiId")->fetchColumn()===1,'Primary contact changed');
    repairAssert(App\Services\LeadContactService::additionalIds($pdo,$multiId)===[31,32],'Additional contacts not stored without primary');
    $promotedId=$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Kontakte ohne Haupt','',$contactWorkflow(''),'',[32,31]);
    repairAssert((int)$pdo->query("SELECT customer_contact_id FROM leads WHERE id=$promotedId")->fetchColumn()===32&&App\Services\LeadContactService::additionalIds($pdo,$promotedId)===[31],'First additional contact not promoted');
    $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Fremder Kontakt','',$contactWorkflow('1'),'',[2]),'Foreign customer contact accepted');
    $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Inaktiver Kontakt','',$contactWorkflow('1'),'',[33]),'Inactive contact accepted');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE subject IN ('Fremder Kontakt','Inaktiver Kontakt')")->fetchColumn()===0,'Rejected contact save left a lead');
    $multiContext=$writer->context(1,$w,$multiId);
    $writer->save(1,$w,$multiId,1,0,$multiContext['expected'],bin2hex(random_bytes(16)),'Kontakte bearbeitet','',$contactWorkflow('1'));
    repairAssert(App\Services\LeadContactService::additionalIds($pdo,$multiId)===[31,32],'Form without contact field removed additional contacts');
    $multiContext=$writer->context(1,$w,$multiId);
    $writer->save(1,$w,$multiId,1,0,$multiContext['expected'],bin2hex(random_bytes(16)),'Kontakte bearbeitet','',$contactWorkflow('1'),'',[]);
    repairAssert(App\Services\LeadContactService::additionalIds($pdo,$multiId)===[],'Clearing additional contacts failed');
    $pdo->exec('DROP TABLE lead_contacts');$pdo->exec('DELETE FROM customer_contacts WHERE id IN (31,32,33)');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_lead_write_audit WHERE lead_id=$newId")->fetchColumn()===2,'Audit/replay count mismatch');
    $pdo->exec('CREATE TABLE lead_entries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED NOT NULL,user_id INT,entry_text LONGTEXT,follow_up_at DATETIME,created_at DATETIME,updated_at DATETIME,FOREIGN KEY(lead_id) REFERENCES leads(id))');
    require __DIR__.'/support/tenant_lead_workflow_cases.php';
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',2)");
    $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Override',''), 'Read override failed to prevent write');
    $pdo->exec('DELETE FROM tenant_user_permission_overrides');
    // Audit failure must roll back the business write as well.
    $pdo->exec("CREATE TRIGGER deny_test_lead_audit BEFORE INSERT ON tenant_lead_write_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rollback check'");
    $before=(int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn();
    try{$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Rollback','');throw new RuntimeException('Audit failure not raised');}catch(PDOException $e){}
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()===$before,'Audit failure left a lead behind');
    $pdo->exec('DROP TRIGGER deny_test_lead_audit');
    // Statistics must use the same complete readable set as the tenant lead list.
    $_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
    $statistics=new \App\Services\LeadStatisticsService($pdo);
    $statisticsPeriod=['from'=>'2020-01-01','to'=>'2100-12-31'];
    $statisticsContext=['actor'=>1,'tenant'=>$w];
    $statisticsReport=$statistics->report($statisticsPeriod,$statisticsContext);
    repairAssert($statisticsReport['total']===$detail->page(1,$w)['count'] && $statisticsReport['total']>50,'Statistics scope or pagination differs from lead reader');
    repairAssert($statistics->companies($statisticsPeriod,$statisticsContext)['total']===$statisticsReport['total'],'Company drilldown differs from tenant report');
    foreach($statisticsReport['employees'] as $person) foreach($person['types'] as $type=>$count) {
        repairAssert($statistics->companies($statisticsPeriod+['employee'=>(string)$person['id'],'type'=>$type],$statisticsContext)['total']===$count,'Company cell scope mismatch');
    }
    repairAssert($statistics->companies($statisticsPeriod,['actor'=>1,'tenant'=>$g])['total']===0,'Company drilldown foreign tenant');
    repairAssert(array_sum($statisticsReport['types'])===$statisticsReport['total'],'Statistics type totals mismatch');
    repairAssert(array_sum(array_column($statisticsReport['employees'],'total'))===$statisticsReport['total'],'Statistics employee totals mismatch');
    repairAssert($statistics->report($statisticsPeriod,['actor'=>1,'tenant'=>$g])['total']===0,'Statistics leaked foreign tenant');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'leads',1)");
    repairAssert($statistics->report($statisticsPeriod,$statisticsContext)['total']===0,'Statistics leaked through information-only permission');
    repairAssert($statistics->companies($statisticsPeriod,$statisticsContext)['total']===0,'Company drilldown information-only permission');
    $pdo->exec('DELETE FROM tenant_user_permission_overrides');
    require __DIR__.'/support/lead_record_access_cases.php';
    require __DIR__.'/support/lead_notification_tenant_cases.php';
    require __DIR__.'/support/lead_auxiliary_tenant_cases.php';
    require __DIR__.'/support/lead_mail_import_tenant_cases.php';
    require __DIR__.'/support/lead_mail_sender_fixture.php';
    require __DIR__.'/support/lead_form_context_cases.php';
    require __DIR__.'/support/lead_tenant_area_cases.php';
    require __DIR__.'/support/lead_mail_write_scope_cases.php';
    require __DIR__.'/support/lead_mail_dispatch_scope_cases.php';
    require __DIR__.'/support/lead_mail_sender_cases.php';
    require __DIR__.'/support/lead_internal_mail_tenant_cases.php';
    require __DIR__.'/support/lead_report_tenant_cases.php';
    require __DIR__.'/support/lead_newsletter_tenant_cases.php';
    require __DIR__.'/support/lead_newsletter_combined_cases.php';
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");repairAssert($reader->page(1,$w,1)['count']===0,'Revoked membership leaked');repairAssert($detail->find(1,$w,1)===null,'Revoked direct lead access');repairAssert($detail->page(1,$w)['count']===0,'Revoked lead list leaked');
    $mustFail(fn()=>$writer->save(1,$w,0,1,0,'',bin2hex(random_bytes(16)),'Revoked',''), 'Revoked member wrote lead');
    repairAssert($statistics->report($statisticsPeriod,$statisticsContext)['total']===0,'Statistics leaked revoked membership');
    repairAssert($statistics->companies($statisticsPeriod,$statisticsContext)['total']===0,'Company drilldown revoked membership');
    $pdo->exec("INSERT INTO roles VALUES(99,'sysadmin','Sysadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(3,99)');
    repairAssert($detail->find(3,$w,1)!==null,'Global sysadmin without membership denied');
    repairAssert($writer->allowed(3,$w),'Global sysadmin write without grant denied');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");
    repairAssert($detail->find(3,$w,1)===null && !$writer->allowed(3,$w),'Locked sysadmin retained access');
    $pdo->exec("UPDATE users SET status='active' WHERE id=3");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');
    repairAssert($detail->find(3,$w,1)===null && !$writer->allowed(3,$w),'Revoked sysadmin retained access');
    echo "Company leads and manual writes: tenant/customer ownership, linked offer/tender rights, contact/address consistency, trash, overrides, sensitive-field exclusion, limit/count and revocation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
