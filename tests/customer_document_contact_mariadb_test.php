<?php
declare(strict_types=1);
// Synthetic local socket only. No application bootstrap or .env.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Services\CustomerDocumentContactService as Contact;
use App\Services\CustomerDocumentService as Documents;
function e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function check(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Unsafe runtime');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
check(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Unsafe database');
$db='weconnect_document_contact_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
try {
 $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150),email VARCHAR(150),status VARCHAR(20),signature_text TEXT); INSERT INTO users VALUES(1,'Original Creator','creator@example.invalid','active',NULL),(2,'Selected Contact','contact@example.invalid','active',NULL),(3,'Global Admin','admin@example.invalid','active',NULL),(4,'Inactive','inactive@example.invalid','locked',NULL),(5,'Reader','reader@example.invalid','active',NULL)");
 $pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50));INSERT INTO roles VALUES(1,'writer','Writer'),(2,'sysadmin','Sysadmin'); CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)); INSERT INTO user_roles VALUES(1,1),(3,2); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(50));INSERT INTO permissions VALUES(1,'customers.edit');CREATE TABLE role_permissions(role_id INT,permission_id INT);INSERT INTO role_permissions VALUES(1,1)");
 $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY);INSERT INTO customers VALUES(1);CREATE TABLE customer_contacts(id INT UNSIGNED PRIMARY KEY);CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY)');
 $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,is_active TINYINT,setting_type VARCHAR(30),label VARCHAR(255),description TEXT,created_at DATETIME,updated_at DATETIME)');
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/242_customer_documents.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec('ALTER TABLE customer_documents ADD offer_company_id INT UNSIGNED NULL');
 $pdo->exec("INSERT INTO customer_documents(id,customer_id,document_type,title,subject,body_html,document_date,created_by,created_at,updated_at) VALUES(1,1,'letter','Test','Subject','<p>{user.name} {user.signature}</p>','2026-10-14',1,NOW(),NOW())");
 $_SESSION=['user_id'=>1];check(!Contact::ready($pdo),'Migration absent');
 $pdo->beginTransaction();Documents::createVersion($pdo,1,1);Contact::save($pdo,1,[],1);$pdo->commit();
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/438_customer_document_responsible_user.sql');
 foreach([1,2] as $_)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 App\Core\DatabaseSchema::cachedColumns($pdo,'customer_documents',true);
 $get=fn()=>$pdo->query('SELECT * FROM customer_documents WHERE id=1')->fetch();
 $save=function($id,$original='',bool $restore=false)use($pdo){$pdo->beginTransaction();try {Contact::save($pdo,1,['responsible_user_id'=>$id,'responsible_user_original'=>$original],(int)$_SESSION['user_id'],$restore);Documents::createVersion($pdo,1,(int)$_SESSION['user_id']);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}};
 $reject=function(callable $fn)use($get){$before=$get();try{$fn();throw new LogicException('Expected rejection');}catch(RuntimeException|PDOException $e){}check($before===$get(),'Rejected change mutated document');};
 $save('2');check((int)$get()['responsible_user_id']===2&&(int)$get()['created_by']===1,'Save/reload or creator');
 $snapshot=json_decode($pdo->query('SELECT snapshot_json FROM customer_document_versions ORDER BY id DESC LIMIT 1')->fetchColumn(),true);check((int)$snapshot['responsible_user_id']===2,'Snapshot selection');
 $event=json_decode($pdo->query("SELECT metadata_json FROM customer_document_events WHERE event_type='responsible_contact_changed' ORDER BY id DESC LIMIT 1")->fetchColumn(),true);check($event['previous_user_id']===null&&$event['responsible_user_id']===2,'Audit');
 $pdo->beginTransaction();Contact::save($pdo,1,[],1);$pdo->commit();check((int)$get()['responsible_user_id']===2,'Old open form lost contact');
 $reject(fn()=>$save('1',''));$reject(fn()=>$save('999','2'));$reject(fn()=>$save('4','2'));$reject(fn()=>$save(['2'],'2'));
 $pdo->exec("UPDATE users SET status='locked' WHERE id=2");$save('2','2');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
 $_SESSION=['user_id'=>3];$save('1','2');check((int)$get()['responsible_user_id']===1,'Sysadmin without grant');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$save('2','1'));$pdo->exec('INSERT INTO user_roles VALUES(3,2)');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$reject(fn()=>$save('2','1'));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $_SESSION=['user_id'=>5];$reject(fn()=>$save('2','1'));
 $_SESSION=['user_id'=>1];$pdo->exec('DELETE FROM user_roles WHERE user_id=1');$reject(fn()=>$save('2','1'));$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec("CREATE TRIGGER reject_contact_audit BEFORE INSERT ON customer_document_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");$reject(fn()=>$save('2','1'));$pdo->exec('DROP TRIGGER reject_contact_audit');
 $save($snapshot['responsible_user_id'],'',true);check((int)$get()['responsible_user_id']===2,'Restore selected contact');
 $save(null,'',true);check($get()['responsible_user_id']===null&&Contact::effectiveUserId($get())===1,'Old version creator fallback');
 $choices=Contact::choices($pdo,null);check(!in_array(4,array_column($choices,'id')),'Inactive candidate');
 $pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('signature_template_html','<p>{name} / {email}</p>',1)");
 $signature=new ReflectionMethod(Documents::class,'documentUserSignatureHtml');
 $html=$signature->invoke(null,$pdo,['created_by'=>1,'responsible_user_id'=>2]);check(str_contains($html,'Selected Contact')&&str_contains($html,'contact@example.invalid')&&!str_contains($html,'Original Creator'),'Actual signature provider selection');
 $vars=Documents::templateVariables(['created_by_name'=>'Original Creator','responsible_user_id'=>2,'responsible_user_name'=>'Selected Contact','_user_signature_html'=>$html]);check($vars['{user.name}']==='Selected Contact'&&str_contains($vars['{user.signature}'],'Selected Contact'),'PDF variable mapping');
 $vars=Documents::templateVariables(['created_by_name'=>'Original Creator']);check($vars['{user.name}']==='Original Creator','Legacy name fallback');

 $pdo->exec("ALTER TABLE customers ADD name VARCHAR(255),ADD name_addition VARCHAR(100),ADD main_customer_number VARCHAR(30),ADD street VARCHAR(100),ADD street_addition VARCHAR(100),ADD zip VARCHAR(30),ADD city VARCHAR(100),ADD country_code VARCHAR(2),ADD email VARCHAR(100)");
 $pdo->exec("UPDATE customers SET name='Synthetic Customer',main_customer_number='TEST1' WHERE id=1");
 $pdo->exec("ALTER TABLE customer_contacts ADD customer_id INT,ADD salutation VARCHAR(20),ADD title VARCHAR(50),ADD first_name VARCHAR(100),ADD last_name VARCHAR(100),ADD email VARCHAR(100),ADD position VARCHAR(100)");
 $pdo->exec("ALTER TABLE offers ADD offer_number VARCHAR(50),ADD customer_id INT,ADD title VARCHAR(255),ADD project_name VARCHAR(255),ADD status VARCHAR(30)");
 App\Services\OfferCompanyService::ensureSchema($pdo);
 $company=App\Services\OfferCompanyService::defaultId($pdo);$pdo->exec('UPDATE customer_documents SET offer_company_id='.$company);
 $request=function(string $method,array $post)use($db):string{
  $pipes=[];$proc=proc_open([PHP_BINARY,__DIR__.'/support/customer_document_contact_request.php',$db,$method,json_encode($post)], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
  fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);check($code===0,'Controller child failed: '.$err);return $out;
 };
 $post=['csrf'=>'synthetic-only','id'=>1,'customer_id'=>1,'customer_contact_id'=>0,'offer_id'=>0,'title'=>'Saved title','subject'=>'Saved subject','body_html'=>'<p>{user.name} {user.signature}</p>','document_date'=>'2026-10-14','responsible_user_id'=>2,'responsible_user_original'=>''];
 $out=$request('edit',$post);check(str_contains($out,'saved=1'),'Controller save redirect: '.$out);
 $doc=Documents::document($pdo,1);check((int)$doc['responsible_user_id']===2&&$doc['responsible_user_name']==='Selected Contact'&&$doc['created_by_name']==='Original Creator','Controller save and actual document reload');
 $currentVersion=(int)$pdo->query('SELECT MAX(id) FROM customer_document_versions')->fetchColumn();
 $post['responsible_user_id']='';$post['responsible_user_original']='2';check(str_contains($request('edit',$post),'saved=1'),'Controller clear');check($get()['responsible_user_id']===null,'Controller clear persists');
 $out=$request('action',['csrf'=>'synthetic-only','id'=>1,'document_action'=>'restore_version','version_id'=>$currentVersion]);check(str_contains($out,'restored=1')&&(int)$get()['responsible_user_id']===2,'Controller restore selection');
 $oldVersion=(int)$pdo->query('SELECT MIN(id) FROM customer_document_versions')->fetchColumn();
 $out=$request('action',['csrf'=>'synthetic-only','id'=>1,'document_action'=>'restore_version','version_id'=>$oldVersion]);check(str_contains($out,'restored=1')&&$get()['responsible_user_id']===null,'Controller old version fallback');

 $loader=require dirname(__DIR__).'/vendor/autoload.php';$loader->setPsr4('App\\',dirname(__DIR__).'/app');
 $tmp=sys_get_temp_dir().'/document-contact-pdf-'.bin2hex(random_bytes(5));mkdir($tmp,0700);
 try {
  $blank=new Mpdf\Mpdf(['tempDir'=>$tmp]);$blank->WriteHTML('<p> </p>');$blank->Output($tmp.'/letterhead.pdf',Mpdf\Output\Destination::FILE);
  $_ENV['APP_KEY']='synthetic-document-contact-test-key-only';
  $setting=$pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
  $setting->execute(['customer_document_letterhead_path',$tmp.'/letterhead.pdf']);
  $setting->execute(['customer_document_pdf_owner_password_encrypted',App\Services\CustomerDocumentPasswordCrypto::encrypt('synthetic-test-only-password')]);
  (new ReflectionProperty(App\Services\SettingsReader::class,'cache'))->setValue(null,null);
  $save('2','');
  [, $pdf]=Documents::pdfBinary($pdo,1,false);check(str_starts_with($pdf,'%PDF-'),'Actual PDF generation');
  $previousAppEnv=$_ENV['APP_ENV']??null;$previousOfferReads=$_ENV['TENANT_OFFER_READS']??null;
  $_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';
  $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
  try { [, $readOnlyPdf]=Documents::pdfBinary($pdo,1,false);check(str_starts_with($readOnlyPdf,'%PDF-'),'Read-only PDF generation'); }
  finally {if($pdo->inTransaction())$pdo->rollBack();if($previousAppEnv===null)unset($_ENV['APP_ENV']);else $_ENV['APP_ENV']=$previousAppEnv;if($previousOfferReads===null)unset($_ENV['TENANT_OFFER_READS']);else $_ENV['TENANT_OFFER_READS']=$previousOfferReads;}
  file_put_contents($tmp.'/contact.pdf',$pdf);file_put_contents($tmp.'/contact-readonly.pdf',$readOnlyPdf);
  $pipes=[];$proc=proc_open(['/opt/homebrew/bin/pdftotext',$tmp.'/contact.pdf','-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$text=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0,'PDF text extraction: '.$err);
  check(str_contains($text,'Selected Contact')&&str_contains($text,'contact@example.invalid')&&!str_contains($text,'Original Creator'),'Generated PDF name/signature');
  $pipes=[];$proc=proc_open(['/opt/homebrew/bin/pdftotext',$tmp.'/contact-readonly.pdf','-'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);$readOnlyText=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);check(proc_close($proc)===0,'Read-only PDF text extraction: '.$err);
  check($readOnlyText===$text,'Read-only PDF content differs from existing renderer');
  echo "PASS: read-only tenant capture renders the same PDF text without schema or catalog writes.\n";
  echo "PASS: actual mPDF output contains selected name/signature and excludes original creator.\n";
 } finally {
  foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}rmdir($tmp);
 }
 echo "PASS: real controller POST save/clear/restore, actual document reload and legacy version fallback.\n";
 echo "PASS: migration repeatability, save/reload, version/restore, creator retention, old forms, conflicts, active candidates, normal writer/reader, Sysadmin without grants, revocation, locked accounts, audit rollback, actual signature and PDF variables.\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE '.$db);}
