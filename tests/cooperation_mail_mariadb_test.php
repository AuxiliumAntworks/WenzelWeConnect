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
$db='weconnect_cooperation_mail_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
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
$access=new CooperationMailAccess($pdo);$data=$access->load(1,20,30);
$binding=fn(array $d):array=>['tenant'=>$d['tenant'],'workspace'=>$d['workspace'],'expected'=>$d['fingerprint'],'request'=>bin2hex(random_bytes(32))];
$input=['to_email'=>'recipient@example.invalid','subject'=>'Eigener Betreff {cooperation.number}','body'=>'Eigener Text & Sonderzeichen','cc_email'=>'cc@example.invalid','bcc_email'=>'bcc@example.invalid','reply_to_email'=>'reply@example.invalid','sender_mailbox_id'=>'0'];
$transport=new class implements MailTransport {public array $messages=[]; public bool $fail=false; public function send(MailMessage $m):bool {$this->messages[]=$m;return !$this->fail;}};
$pdf='%PDF-1.4 synthetic cooperation bytes';
$prepare=static fn($d,$m,$id)=>['message'=>$m,'transport'=>$transport,'verify'=>static function(){}];
$service=new CooperationMailService($dispatchPdo,fn($d)=>['kooperationsvereinbarung-'.$d['agreement']['agreement_number'].'.pdf',$pdf],$prepare,fn($d,$b)=>'<p>'.htmlspecialchars($b).'</p>');
$b=$binding($data);$before=$pdo->query('SELECT * FROM offers')->fetchAll();
cmCheck($service->send(1,20,30,$b,$input)==='sent','Send');
cmCheck(count($transport->messages)===1,'One transport');
$m=$transport->messages[0];cmCheck($m->subject==='Eigener Betreff KV26-00030'&&str_contains($m->body,'Eigener Text &amp; Sonderzeichen'),'Own text and variables');
cmCheck($m->attachments[0]['content']===$pdf&&$m->attachments[0]['name']==='kooperationsvereinbarung-KV26-00030.pdf','Cooperation attachment');
$row=$pdo->query('SELECT * FROM cooperation_mail_deliveries')->fetch();cmCheck($row['pdf_content']===$pdf&&$row['pdf_sha256']===hash('sha256',$pdf),'Exact evidence');
cmCheck($pdo->query('SELECT * FROM offers')->fetchAll()===$before,'Offer and status unchanged');
cmCheck($service->send(1,20,30,$b,$input)==='sent'&&count($transport->messages)===1,'Replay never resends');
cmReject(fn()=>$service->send(1,20,30,$b,array_replace($input,['subject'=>'Changed'])),'Changed replay blocked');
foreach([['to_email'=>'bad'],['subject'=>"Header\r\nBcc: victim@example.invalid"],['cc_email'=>'bad'],['body'=>'{"blocks":[]}'],['body'=>[]],['sender_mailbox_id'=>-1]] as $bad)cmReject(fn()=>CooperationMailService::input(array_replace($input,$bad)),'Bad input');
cmReject(fn()=>$access->load(1,20,31),'Foreign child');cmReject(fn()=>$access->load(1,21,31),'Foreign legacy tenant');
$pdo->exec("UPDATE offers SET status='approved' WHERE id=20");cmReject(fn()=>$access->load(1,20,30),'Unaccepted');$pdo->exec("UPDATE offers SET status='accepted' WHERE id=20");
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");cmReject(fn()=>$access->load(1,20,30),'Blocked sysadmin');$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');cmReject(fn()=>$access->load(1,20,30),'Role revocation');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$_SESSION['user_id']=2;$d=$access->load(2,20,30);cmCheck($d['actor']===2,'Normal sender with grant');$pdo->exec('DELETE FROM role_permissions');cmReject(fn()=>$access->load(2,20,30),'Mail grant revoked');$_SESSION['user_id']=1;
$b=$binding($data);$pdo->exec("UPDATE cooperation_agreements SET intro_text='Changed' WHERE id=30");cmReject(fn()=>$service->send(1,20,30,$b,$input),'Stale form');$pdo->exec("UPDATE cooperation_agreements SET intro_text='Intro' WHERE id=30");
$transport->fail=true;$b=$binding($data);cmCheck($service->send(1,20,30,$b,$input)==='uncertain','Unconfirmed transport');$count=count($transport->messages);cmCheck($service->send(1,20,30,$b,$input)==='uncertain'&&count($transport->messages)===$count,'Uncertain replay never resends');$transport->fail=false;
$pdo->exec("CREATE TRIGGER fail_cooperation_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$count=count($transport->messages);$rows=$pdo->query('SELECT COUNT(*) FROM cooperation_mail_deliveries')->fetchColumn();cmReject(fn()=>$service->send(1,20,30,$binding($data),$input),'Audit abort');cmCheck(count($transport->messages)===$count&&$pdo->query('SELECT COUNT(*) FROM cooperation_mail_deliveries')->fetchColumn()===$rows,'Audit rollback before transport');$pdo->exec('DROP TRIGGER fail_cooperation_audit');
$revoke=new CooperationMailService($dispatchPdo,fn($d)=>['kv.pdf',$pdf],static function($d,$m,$id)use($pdo,$transport){$pdo->exec("UPDATE users SET status='locked' WHERE id=1");return ['message'=>$m,'transport'=>$transport,'verify'=>static function(){}];},fn($d,$b)=>$b);
cmReject(fn()=>$revoke->send(1,20,30,$binding($data),$input),'Revoked during preparation');cmCheck(count($transport->messages)===$count,'No transport after revoke');$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$s=$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');$s->execute(['cooperation_mail_subject','Gespeichert {cooperation.number}']);$s->execute(['cooperation_mail_body','{"blocks":[{"type":"paragraph","data":{"text":"<b>Eigener Vorschlag</b> {customer.name}"}}]}']);
$defaults=CooperationMailTemplateService::defaults($pdo,$data);cmCheck($defaults['subject']==='Gespeichert KV26-00030'&&str_contains($defaults['body'],'<b>Eigener Vorschlag</b>')&&str_contains($defaults['body'],'Testkunde &amp; Partner'),'Saved rich template and escaped variables');
cmCheck(TenantMailTemplateStore::read($pdo,'cooperation_mail_subject','fallback',22)!=='Gespeichert {cooperation.number}','Other tenant never gets legacy text');
echo "Cooperation mail: native migration, attachment/evidence, custom text, replay, input, live permissions, stale context, uncertain transport, audit rollback and template isolation passed.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`'); }
