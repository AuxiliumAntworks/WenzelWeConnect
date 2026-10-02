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
$database = 'weconnect_tender_detail_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20))");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'Visible person','active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel'];$g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(1,$g,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders',1),($g,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'reader','Reader'),(2,$g,'reader','Reader')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1),(1,$g,2)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders',2),($g,2,'tenders',2)");
    $pdo->exec("CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(100),main_customer_number VARCHAR(40))");
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared company','123'),(2,'Other company','456')");
    $pdo->exec("CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(100),last_name VARCHAR(100))");
    $pdo->exec("INSERT INTO customer_contacts VALUES(1,2,'Wrong','Customer'),(2,1,'Right','Contact')");
    $pdo->exec("ALTER TABLE customer_contacts ADD position VARCHAR(100), ADD department VARCHAR(100), ADD email VARCHAR(100), ADD phone VARCHAR(100), ADD mobile VARCHAR(100), ADD status VARCHAR(20)");
    $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100))");
    $pdo->exec("INSERT INTO wenzel_contacts VALUES(1,'Inside'),(2,'Sales')");
    $pdo->exec("ALTER TABLE users ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE tenders(id INT PRIMARY KEY,tenant_id INT,customer_id INT,customer_contact_id INT,title VARCHAR(255),description TEXT,status_code VARCHAR(40),priority_code VARCHAR(40),submission_deadline DATETIME,created_at DATETIME,updated_at DATETIME,category_code VARCHAR(40),tender_link TEXT,portal_username TEXT,portal_password_encrypted TEXT,price_request_mail_text TEXT,processor_contact_id INT,sales_contact_id INT,expected_revenue DECIMAL(12,2),expected_revenue_period VARCHAR(20),closing_probability INT)");
    $pdo->exec("INSERT INTO tenders VALUES(1,$w,1,1,'Visible tender','Description','draft','normal','2026-12-31 12:00:00',NOW(),NOW(),'annual','javascript:alert(1)','Portal user','NEVER_SECRET','Request mail',1,2,300000,'year',25),(2,$g,2,1,'FOREIGN TENDER','','draft','normal',NULL,NOW(),NOW(),NULL,NULL,NULL,'FOREIGN SECRET',NULL,NULL,NULL,NULL,NULL,NULL)");
    $pdo->exec("CREATE TABLE tender_statuses(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),is_active TINYINT,is_final TINYINT,sort_order INT)");
    $pdo->exec("INSERT INTO tender_statuses VALUES(1,'draft','Entwurf',1,0,1)");
    $pdo->exec("CREATE TABLE tender_documents(id INT PRIMARY KEY,tender_id INT,document_group VARCHAR(30),original_name VARCHAR(255),size_bytes BIGINT,version_no INT,created_at DATETIME)");
    $pdo->exec("INSERT INTO tender_documents VALUES(1,1,'original','visible.txt',20,1,NOW()),(2,2,'original','FOREIGN DOCUMENT',20,1,NOW()),(3,1,'working','REMOVED DOCUMENT',20,1,NOW())");
    $pdo->exec("ALTER TABLE tender_documents ADD note TEXT NULL");
    $pdo->exec("CREATE TABLE tenant_tender_document_versions(document_id INT,previous_document_id INT)");
    $pdo->exec("CREATE TABLE tenant_tender_document_removals(document_id INT,tenant_id INT,tender_id INT,actor_id INT,occurred_at DATETIME(6))");
    $pdo->exec("INSERT INTO tenant_tender_document_removals VALUES(3,$w,1,1,NOW(6))");
    $pdo->exec("CREATE TABLE tender_price_requests(id INT PRIMARY KEY,tender_id INT,request_type VARCHAR(40),reference_text TEXT,description TEXT,status_code VARCHAR(40),internal_due_at DATETIME,created_at DATETIME,created_by INT,assigned_user_id INT,assigned_contact_id INT,access_token TEXT)");
    $pdo->exec("INSERT INTO tender_price_requests VALUES(1,1,'price_request','Internal','Description','internal_open',NOW(),NOW(),1,1,NULL,'NEVER_TOKEN'),(2,1,'price_request','Historical','Description','accepted',NOW(),NOW(),1,NULL,1,'NEVER_LEGACY_TOKEN'),(3,2,'price_request','FOREIGN REQUEST','FOREIGN','open',NOW(),NOW(),1,1,NULL,'FOREIGN TOKEN')");
    $pdo->exec("CREATE TABLE tenant_tender_request_writes(request_id INT,tender_id INT,tenant_id INT,actor_id INT,occurred_at DATETIME(6))");
    $pdo->exec("INSERT INTO tenant_tender_request_writes VALUES(1,1,$w,1,NOW(6)),(3,2,$g,1,NOW(6))");
    $pdo->exec("CREATE TABLE tender_price_request_messages(id INT PRIMARY KEY,request_id INT,sender_user_id INT,sender_name TEXT,message_text TEXT,is_result TINYINT,created_at DATETIME)");
    $pdo->exec("INSERT INTO tender_price_request_messages VALUES(1,1,1,'Visible sender','Visible reply',0,NOW()),(2,2,NULL,'Historical sender','Historical reply',1,NOW()),(3,3,1,'FOREIGN','FOREIGN MESSAGE',0,NOW())");
    $pdo->exec("CREATE TABLE tender_price_request_documents(request_id INT,document_id INT)");
    $pdo->exec("INSERT INTO tender_price_request_documents VALUES(1,1),(1,2),(1,3),(3,2)");
    $pdo->exec("CREATE TABLE tenant_tender_reply_documents(message_id INT,request_id INT,tenant_id INT,tender_id INT,document_id INT)");
    $pdo->exec("INSERT INTO tenant_tender_reply_documents VALUES(1,1,$w,1,1),(1,1,$g,1,2),(3,1,$w,1,1)");
    $pdo->exec("CREATE TABLE tender_price_request_message_attachments(message_id INT,request_id INT,tender_document_id INT)");
    $pdo->exec("INSERT INTO tender_price_request_message_attachments VALUES(2,2,1),(2,3,2)");
    $pdo->exec("CREATE TABLE tender_notes(id INT PRIMARY KEY,tender_id INT,body_html TEXT,status_code VARCHAR(40),created_at DATETIME,updated_at DATETIME,created_by INT,document_id INT)");
    $pdo->exec("INSERT INTO tender_notes VALUES(1,1,'Visible note','note',NOW(),NULL,1,1),(2,2,'FOREIGN NOTE','note',NOW(),NULL,1,2)");
    $pdo->exec("CREATE TABLE tender_activity_log(id INT PRIMARY KEY,tender_id INT,event_type VARCHAR(40),message TEXT,created_at DATETIME,actor_user_id INT,metadata_json TEXT)");
    $pdo->exec("INSERT INTO tender_activity_log VALUES(1,1,'created','Visible activity',NOW(),1,'SECRET METADATA'),(2,2,'created','FOREIGN ACTIVITY',NOW(),1,'FOREIGN METADATA')");
    foreach (MigrationRunner::splitStatements(explode('ALTER TABLE',file_get_contents(dirname(__DIR__).'/_database/migrations/147_tender_general_reminders.sql'))[0]) as $sql)$pdo->exec($sql);
    $pdo->exec("INSERT INTO tender_general_reminders(tender_id,title,created_at,updated_at) VALUES(1,'Visible reminder',NOW(),NOW()),(2,'FOREIGN REMINDER',NOW(),NOW())");
    $pdo->exec('CREATE TABLE tender_note_images(id INT PRIMARY KEY,tender_id INT,note_id INT)');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $detail=new App\Tenancy\TenantTenderDetail($pdo);
    $result=$detail->page(1,$w,1);
    repairAssert($result['t']['customer_contact_name']==='Bisherigen Ansprechpartner neu auswählen oder entfernen'&&$result['t']['tender_link']===''&&$result['t']['has_portal_password']==1,'Contact association, unsafe URL or password-presence projection failed');
    repairAssert(!$result['canDocuments']&&$result['documents']===[]&&$result['requestDocuments']===[]&&$result['messageAttachments']===[],'Separate document authority bypassed');
    repairAssert(!isset($result['tenderNotes'][0]['document_name'])&&!isset($result['t']['expected_revenue']),'Document or sales projection bypassed');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders.documents',1)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.documents',2)");
    $result=$detail->page(1,$w,1,true);
    repairAssert(count($result['documents'])===1&&$result['documents'][0]['original_name']==='visible.txt','Document tenant/removal isolation failed');
    repairAssert(count($result['requestDocuments'][1])===1&&count($result['messageAttachments'][1])===1&&count($result['messageAttachments'][2])===1,'Cross-parent attachment link accepted');
    repairAssert($result['counts']['requests']===2&&$result['counts']['open_requests']===1&&$result['counts']['messages']===2,'History/count restoration failed');
    repairAssert($result['tenderNotes'][0]['document_name']==='visible.txt'&&count($result['reminderRules'])===1&&count($result['activity'])===3,'Notes/reminder/activity restoration failed');
    repairAssert(!preg_match('/FOREIGN|NEVER_|SECRET METADATA/',json_encode($result)),'Foreign data, credentials, token or metadata leaked');
    $blocked=static function(callable $call):void{try{$call();}catch(DomainException){return;}throw new RuntimeException('Expected access denial');};
    $blocked(fn()=>$detail->page(1,$w,2));
    $pdo->exec("DELETE FROM tenant_role_permissions WHERE tenant_id=$w AND scope_code='tenders'");$blocked(fn()=>$detail->page(1,$w,1));
    $pdo->exec("INSERT INTO roles(id,code,name) VALUES(99,'sysadmin','SYSADMIN'); INSERT INTO user_roles(user_id,role_id) VALUES(1,99); DELETE FROM tenant_user_roles WHERE user_id=1; DELETE FROM user_tenant_memberships WHERE user_id=1");
    repairAssert($detail->page(1,$w,1)['canDocuments'],'Global sysadmin without membership/grants denied');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$blocked(fn()=>$detail->page(1,$w,1));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1; DELETE FROM user_roles WHERE user_id=1");$blocked(fn()=>$detail->page(1,$w,1));
    echo "Tender detail: tenant isolation, full history, document rights, masked secrets, global sysadmin, account/role revocation passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
