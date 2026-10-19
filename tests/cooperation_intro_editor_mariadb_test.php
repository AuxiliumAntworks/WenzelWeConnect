<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\{CooperationMailAccess,CooperationMailService,CooperationMailTemplateService,MailMessage,MailTransport,TenantMailTemplateStore};
use App\Database\MigrationRunner;
function cmCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
function cmReject(callable $fn,string $message): void {try{$fn();}catch(Throwable $e){return;}throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
cmCheck(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Instance guard');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$r=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
cmCheck(realpath($r['path'])===realpath($runtime.'/data')&&(int)$r['isolated']===1&&$r['events']==='OFF','Isolated server only');
$db='weconnect_cooperation_edit_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
$pdo->exec('USE `'.$db.'`');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_SESSION=['user_id'=>1];$_ENV['APP_ENV']='test';
foreach([
"CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),name VARCHAR(100),email VARCHAR(254))",
"CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))",
"CREATE TABLE user_roles(user_id INT,role_id INT)",
"CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))",
"CREATE TABLE role_permissions(role_id INT,permission_id INT)",
"CREATE TABLE app_tenants(id BIGINT PRIMARY KEY,code VARCHAR(30),name VARCHAR(100),access_enabled TINYINT)",
"CREATE TABLE tenant_operation_primary(id INT PRIMARY KEY,tenant_id BIGINT)",
"CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,is_active TINYINT)",
"CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(100),email VARCHAR(254))",
"CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,email VARCHAR(254),salutation VARCHAR(20),title VARCHAR(40),first_name VARCHAR(50),last_name VARCHAR(50))",
"CREATE TABLE offers(id INT PRIMARY KEY,tenant_id BIGINT,customer_id INT,customer_contact_id INT,offer_number VARCHAR(50),title VARCHAR(100),status VARCHAR(20),hidden_at DATETIME NULL)",
"CREATE TABLE cooperation_agreements(id INT PRIMARY KEY,offer_id INT,agreement_number VARCHAR(50),original_offer_number VARCHAR(50),intro_text TEXT)",
"CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(30),entity_id VARCHAR(30),new_data LONGTEXT,created_at DATETIME)",
"INSERT INTO users VALUES(1,'active','Test Sysadmin','actor@example.invalid'),(2,'active','Editor','editor@example.invalid'),(3,'locked','Locked','locked@example.invalid')",
"INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor')",
"INSERT INTO user_roles VALUES(1,1),(2,2),(3,1)",
"INSERT INTO permissions VALUES(1,'offers.mail')",
"INSERT INTO role_permissions VALUES(2,1)",
"INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel',1),(22,'other','Other',1)",
"INSERT INTO tenant_operation_primary VALUES(1,11)",
"INSERT INTO customers VALUES(10,'Testkunde & Partner','recipient@example.invalid')",
"INSERT INTO offers VALUES(20,11,10,NULL,'AN26-00020','Testangebot','accepted',NULL),(21,22,10,NULL,'X26-00021','Fremdmandant','accepted',NULL)",
"INSERT INTO cooperation_agreements VALUES(30,20,'KV26-00030','AN26-00020','Intro'),(31,21,'KV26-00031','X26-00021','Foreign')",
] as $sql)$pdo->exec($sql);
for($i=0;$i<2;$i++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/452_cooperation_mail_deliveries.sql')) as $sql)$pdo->exec($sql);
// Exercise dispatch with the same audited PDO wrapper used by the application.
$dispatchPdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$dispatchPdo);

$pdo->exec('ALTER TABLE cooperation_agreements ADD updated_by INT NULL, ADD updated_at DATETIME NULL');
$pdo->exec("UPDATE permissions SET code='offers.edit' WHERE id=1");
$editor=new App\Services\CooperationIntroEditor($dispatchPdo);
$bind=fn($d)=>['tenant'=>$d['tenant'],'workspace'=>$d['workspace'],'expected'=>$d['fingerprint']];
$data=$editor->load(1,20,30);$binding=$bind($data);
$beforeOffers=$pdo->query('SELECT * FROM offers')->fetchAll();
$beforeAgreement=$data['agreement'];
$pdo->exec("INSERT INTO cooperation_mail_deliveries(tenant_id,offer_id,agreement_id,request_key,payload_hash,actor_id,from_email,to_email,cc_email,bcc_email,reply_to_email,subject,body,filename,pdf_sha256,pdf_content,status,created_at) VALUES(11,20,30,'synthetic-request','fingerprint',1,'sender@example.invalid','recipient@example.invalid','','','','Old subject','Old message','kv.pdf','hash','%PDF historical','sent',NOW())");
$history=$pdo->query('SELECT * FROM cooperation_mail_deliveries')->fetchAll();
$text='{"blocks":[{"type":"paragraph","data":{"text":"Geänderter <b>Einleitungstext</b> {customer.name}"}}]}';
$editor->save(1,20,30,$binding,$text);
$loaded=$editor->load(1,20,30);
cmCheck($loaded['agreement']['intro_text']===$text,'Save and reopen rich text');
foreach($beforeAgreement as $key=>$value)if(!in_array($key,['intro_text','updated_by','updated_at'],true))cmCheck($loaded['agreement'][$key]===$value,'Agreement preserved: '.$key);
cmCheck($pdo->query('SELECT * FROM offers')->fetchAll()===$beforeOffers,'Source offer unchanged');
cmCheck($pdo->query('SELECT * FROM cooperation_mail_deliveries')->fetchAll()===$history,'Sent PDF/mail snapshot unchanged');
cmCheck($pdo->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='offer.cooperation.intro.updated'")->fetchColumn()==1,'Actual edit audited');
cmReject(fn()=>$editor->save(1,20,30,$binding,'Overwrite'),'Concurrent old form rejected');
cmCheck($editor->load(1,20,30)['agreement']['intro_text']===$text,'Conflict preserves saved version');
$editor->save(1,20,30,$bind($loaded),$text);
cmCheck($editor->load(1,20,30)['fingerprint']===$loaded['fingerprint'],'No-op does not change revision');
foreach([null,[],false,'','{"blocks":[]}',str_repeat('x',1000001),"\xff"] as $bad)cmReject(fn()=>$editor->save(1,20,30,$bind($loaded),$bad),'Invalid input blocked');
cmReject(fn()=>$editor->load(1,20,31),'Wrong agreement');cmReject(fn()=>$editor->load(1,21,31),'Foreign tenant');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");cmReject(fn()=>$editor->save(1,20,30,$bind($loaded),'Denied'),'Locked actor on save');$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');cmReject(fn()=>$editor->save(1,20,30,$bind($loaded),'Denied'),'Role revoked on save');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$_SESSION['user_id']=2;$normal=$editor->load(2,20,30);$editor->save(2,20,30,$bind($normal),'Normal user text');
$pdo->exec('DELETE FROM role_permissions');cmReject(fn()=>$editor->save(2,20,30,$bind($normal),'Denied'),'Edit grant revoked');
$_SESSION['user_id']=1;$loaded=$editor->load(1,20,30);
$pdo->exec("CREATE TRIGGER fail_cooperation_edit_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
cmReject(fn()=>$editor->save(1,20,30,$bind($loaded),'Rollback text'),'Audit failure rolls back');
cmCheck($editor->load(1,20,30)['agreement']===$loaded['agreement'],'Atomic rollback');
$pdo->exec('DROP TRIGGER fail_cooperation_edit_audit');
$pdo->exec("UPDATE offers SET status='approved' WHERE id=20");cmReject(fn()=>$editor->load(1,20,30),'Acceptance gate');
cmCheck($pdo->query('SELECT * FROM cooperation_mail_deliveries')->fetchAll()===$history,'Historical deliveries still exact');
echo "Cooperation intro: save/reopen, source and sent snapshot preservation, conflict, no-op, invalid input, tenant/child scope, account/role/grant revocation and audit rollback passed.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`'); }
