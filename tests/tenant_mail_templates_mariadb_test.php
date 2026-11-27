<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{TenantMailTemplateStore as Store,TenantMailTemplateAdministration as Admin,TenantMailTemplateActivation as Activation,SettingsReader,OfferSettingStore};
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $action,string $class):void{try{$action();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$class);}
$uid=posix_geteuid();$runtime=getenv('DOCUMENT_RECIPIENT_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_mail_templates_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
$pdo->exec('USE `'.$db.'`');
foreach([
"CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))",
"CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))",
"CREATE TABLE user_roles(user_id INT,role_id INT)",
"CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))",
"CREATE TABLE role_permissions(role_id INT,permission_id INT)",
"CREATE TABLE app_tenants(id BIGINT UNSIGNED PRIMARY KEY,code VARCHAR(30),name VARCHAR(100),access_enabled TINYINT)",
"CREATE TABLE user_tenant_memberships(user_id INT,tenant_id BIGINT UNSIGNED,status VARCHAR(20))",
"CREATE TABLE tenant_operation_primary(id INT PRIMARY KEY,tenant_id BIGINT UNSIGNED)",
"CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value LONGTEXT,is_active TINYINT)",
"INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')",
"INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'superadmin','Superadmin')",
"INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3)",
"INSERT INTO permissions VALUES(1,'settings.mail')",
"INSERT INTO role_permissions VALUES(2,1)",
"INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel',1),(22,'other','Other tenant',1),(33,'setup','Setup tenant',0)",
"INSERT INTO tenant_operation_primary VALUES(1,11)",
"INSERT INTO user_tenant_memberships VALUES(2,22,'active'),(4,22,'active')",
] as $sql)$pdo->exec($sql);
$json='{"blocks":[{"type":"paragraph","data":{"text":"Wenzel custom {tender.title} &amp; {{user.name}}"}}]}';
$s=$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)');$s->execute(['tender_final_documents_mail_body',$json]);$s->execute(['offer_mail_default_subject','Only Wenzel {offer.number}']);
$s->execute(['tender_submission_mail_body','Recently saved Wenzel submission {download.url}']);
check(SettingsReader::offer($pdo,'offer_mail_default_subject','before')==='Only Wenzel {offer.number}','Legacy compatibility');
check(Store::submissionDefaults($pdo,11,['title'=>'Existing tender'])['body']==='Recently saved Wenzel submission {download.url}','Before activation the verified primary tenant uses the current saved template');
check(Store::submissionDefaults($pdo,22,['title'=>'Other tender'])['body']!== 'Recently saved Wenzel submission {download.url}','Before activation other tenants cannot inherit Wenzel texts');
$pdo->exec("UPDATE app_tenants SET code='unconfirmed' WHERE id=11");
check(Store::submissionDefaults($pdo,11,['title'=>'Unconfirmed owner'])['body']!== 'Recently saved Wenzel submission {download.url}','Unconfirmed primary owner cannot consume legacy templates');
$pdo->exec("UPDATE app_tenants SET code='wenzel' WHERE id=11");
for($pass=0;$pass<2;$pass++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql)$pdo->exec($sql);
check(Store::submissionDefaults($pdo,11,['title'=>'After schema'])['body']==='Recently saved Wenzel submission {download.url}','Schema installation alone preserves saved templates');
$pdo->exec('INSERT INTO mail_template_binding(id,legacy_tenant_id,is_active) VALUES(1,11,0)');
check(Store::submissionDefaults($pdo,11,['title'=>'Inactive binding'])['body']==='Recently saved Wenzel submission {download.url}','Inactive binding preserves owner templates');
check(Store::submissionDefaults($pdo,22,['title'=>'Other tenant'])['body']!== 'Recently saved Wenzel submission {download.url}','Inactive binding isolates other tenants');
$pdo->exec("UPDATE offer_settings SET setting_value='Latest saved text {download.url}' WHERE setting_key='tender_submission_mail_body'");
$activation=new Activation($pdo);rejected(fn()=>$activation->activate(3),DomainException::class);$activation->activate(1);
check(Store::submissionDefaults($pdo,11,['title'=>'After activation'])['body']==='Latest saved text {download.url}','Activation imports the latest saved text, not a stale preview');
check(Store::set($pdo,11)['values']['tender_final_documents_mail_body']===$json,'Exact custom editor payload import');
check(!$activation->activate(1)['changed'],'Repeat activation must not overwrite');
check(SettingsReader::offer($pdo,'offer_mail_default_subject','fallback')==='Only Wenzel {offer.number}','Legacy owner binding');
check(SettingsReader::offer($pdo,'offer_mail_default_subject','fallback',22)==='Ihr Angebot {offer.number}','No tenant leakage through warm global cache');
check(OfferSettingStore::get($pdo,'offer_mail_default_subject','fallback',22)==='Ihr Angebot {offer.number}','Both readers tenant scoped');
check(SettingsReader::offer($pdo,'offer_mail_internal_body','legacy fallback',11)==='legacy fallback','Existing absent-key fallback');
$_SESSION['tenant_workspace']=['tenant'=>22];check(Store::read($pdo,'offer_mail_default_subject')==='Only Wenzel {offer.number}','Background job never uses session');
Store::within($pdo,22,function()use($pdo){check(Store::read($pdo,'offer_mail_default_subject')==='Ihr Angebot {offer.number}','Explicit invitation context');rejected(fn()=>Store::within($pdo,11,static function(){throw new DomainException('test');}),DomainException::class);check(Store::tenant($pdo)===22,'Nested context restored after exception');});
check(Store::tenant($pdo)===11,'Worker context restored after callback');
$admin=new Admin($pdo);check(count($admin->contexts(1))===4,'Sysadmin all tenants plus base, no memberships');check(count($admin->contexts(2))===1,'Member limited to own tenant');$admin->authorize(1,33);$admin->authorize(4,22);rejected(fn()=>$admin->authorize(4,11),DomainException::class);rejected(fn()=>$admin->authorize(2,11),DomainException::class);rejected(fn()=>$admin->authorize(3,11),DomainException::class);
$recipientKey='public_request_document_order_internal_to';
check(!Store::inheritable($recipientKey),'Document recipients never inherited');
$docInput=[];foreach(Store::catalog() as $key=>$meta){$docInput[$key]=Store::default($key);$docInput['sources'][$key]='own';}
$docInput[$recipientKey]=' first@example.com, SECOND@example.com, first@example.com ';
$admin->save(1,33,0,1,$docInput);
check(Store::read($pdo,$recipientKey,'',33)==='first@example.com, SECOND@example.com','Multiple recipients normalized and saved');
check(Store::read($pdo,$recipientKey,'',22)==='' && Store::read($pdo,$recipientKey,'',11)==='','No cross-tenant recipient inheritance');
$docOld=$docInput;unset($docOld[$recipientKey]);$admin->save(1,33,1,1,$docOld);
check(Store::read($pdo,$recipientKey,'',33)==='first@example.com, SECOND@example.com','Open old form cannot erase document recipients');
$invalid=$docInput;$invalid[$recipientKey]='valid@example.com, invalid';
rejected(fn()=>$admin->save(1,33,2,1,$invalid),InvalidArgumentException::class);
check(Store::set($pdo,33)['revision']===2,'Invalid list changes nothing');
rejected(fn()=>$admin->save(2,33,2,1,$docInput),DomainException::class);
rejected(fn()=>$admin->save(3,33,2,1,$docInput),DomainException::class);
rejected(fn()=>$admin->save(1,0,1,1,$docInput),InvalidArgumentException::class);
$beforeAudit=(int)$pdo->query('SELECT COUNT(*) FROM tenant_mail_template_audit WHERE tenant_id=33')->fetchColumn();
check($beforeAudit===2,'Recipient writes have atomic audits');
$docInput[$recipientKey]='';$admin->save(1,33,2,1,$docInput);
check(Store::read($pdo,$recipientKey,'fallback',33)==='','Explicit clearing is stored');
$pdo->exec("CREATE TRIGGER doc_recipient_audit_fail BEFORE INSERT ON tenant_mail_template_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$docInput[$recipientKey]='rollback@example.com';rejected(fn()=>$admin->save(1,33,3,1,$docInput),PDOException::class);
$pdo->exec('DROP TRIGGER doc_recipient_audit_fail');
check(Store::set($pdo,33)['revision']===3 && Store::read($pdo,$recipientKey,'',33)==='','Audit failure rolls recipient write back');
$input=[];foreach(Store::catalog() as $key=>$meta){$input[$key]=Store::default($key);$input['sources'][$key]='base';}
$input['sources']['offer_mail_default_subject']='own';$input['offer_mail_default_subject']='Own tenant';$admin->save(2,22,0,1,$input);
check(Store::read($pdo,'offer_mail_default_subject','',22)==='Own tenant','Save and reload own values');check(Store::read($pdo,'offer_mail_default_subject','',11)==='Only Wenzel {offer.number}','Other tenant unchanged');
rejected(fn()=>$admin->save(2,22,0,1,$input),App\Tenancy\PermissionConflict::class);
$base=$input;unset($base['sources']);$base['offer_mail_default_subject']='New neutral';$admin->save(1,0,1,1,$base);
check(Store::read($pdo,'offer_mail_default_subject','',22)==='Own tenant','Own value remains after base change');
rejected(fn()=>$admin->save(2,22,1,1,$input),App\Tenancy\PermissionConflict::class);
$input['sources']['offer_mail_default_subject']='base';$admin->save(2,22,1,2,$input);check(Store::read($pdo,'offer_mail_default_subject','',22)==='New neutral','Inheritance restored');
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");rejected(fn()=>$admin->save(2,22,2,2,$input),DomainException::class);$pdo->exec("UPDATE users SET status='active' WHERE id=2");
$wenzel=[];
foreach(Store::catalog() as $key=>$meta){$wenzel[$key]=Store::read($pdo,$key,(string)$meta['default'],11);$wenzel['sources'][$key]='own';}
$wenzel['offer_mail_default_subject']='Updated Wenzel text';
$wenzel['tender_submission_mail_body']='Updated submission with {download.url}';
$admin->save(1,11,1,2,$wenzel);
check(SettingsReader::offer($pdo,'offer_mail_default_subject')==='Updated Wenzel text','Existing modules without tenant see later Wenzel edits despite warm legacy cache');
check(OfferSettingStore::get($pdo,'offer_mail_default_subject')==='Updated Wenzel text','Legacy setting-store consumers keep Wenzel fallback');
check(Store::submissionDefaults($pdo,11,['title'=>'Reloaded tender'])['body']==='Updated submission with {download.url}','Tender prefill immediately uses the edited tenant template');
check(Store::read($pdo,'offer_mail_default_subject','',22)==='New neutral','Wenzel edits never alter other tenants or the shared fallback');
$wenzel['cooperation_mail_subject']='Eigener KV Betreff';
$wenzel['cooperation_mail_body']='{"blocks":[{"type":"paragraph","data":{"text":"<b>Eigener KV Text</b> {cooperation.number}"}}]}';
$admin->save(1,11,2,2,$wenzel);
check(Store::read($pdo,'cooperation_mail_subject','',11)==='Eigener KV Betreff','Cooperation subject save/reload');
check(str_contains(Store::read($pdo,'cooperation_mail_body','',11),'Eigener KV Text'),'Cooperation rich body save/reload');
$oldForm=$wenzel;foreach(array_keys($oldForm) as $key)if(str_starts_with($key,'cooperation_mail_')){unset($oldForm[$key],$oldForm['sources'][$key]);}
$admin->save(1,11,3,2,$oldForm);
check(Store::read($pdo,'cooperation_mail_subject','',11)==='Eigener KV Betreff','Open old form preserves new template');
check(Store::read($pdo,'cooperation_mail_subject','',22)!=='Eigener KV Betreff','New template remains tenant scoped');
$wenzel['sources']['cooperation_mail_subject']='base';unset($wenzel['cooperation_mail_subject']);
$admin->save(1,11,4,2,$wenzel);
check(Store::read($pdo,'cooperation_mail_subject','',11)===Store::default('cooperation_mail_subject'),'Disabled field with base source restores inheritance');
// 27.11.2026: forms opened before the tender approval template existed keep working.
$withApproval=$wenzel;$withApproval['cooperation_mail_subject']=Store::default('cooperation_mail_subject');$withApproval['sources']['cooperation_mail_subject']='base';
$withApproval['tender_approval_request_subject']='Eigene Freigabe {tender.title}';$withApproval['sources']['tender_approval_request_subject']='own';
$withApproval['tender_approval_request_body']=Store::default('tender_approval_request_body');$withApproval['sources']['tender_approval_request_body']='base';
$admin->save(1,11,5,2,$withApproval);
check(Store::read($pdo,'tender_approval_request_subject','',11)==='Eigene Freigabe {tender.title}','Approval template save/reload');
$beforeApproval=$withApproval;unset($beforeApproval['tender_approval_request_subject'],$beforeApproval['tender_approval_request_body'],$beforeApproval['sources']['tender_approval_request_subject'],$beforeApproval['sources']['tender_approval_request_body']);
$admin->save(1,11,6,2,$beforeApproval);
check(Store::read($pdo,'tender_approval_request_subject','',11)==='Eigene Freigabe {tender.title}','Old form preserves own approval template');
check(!array_key_exists('tender_approval_request_body',Store::set($pdo,11)['values'])&&Store::read($pdo,'tender_approval_request_body','',11)===Store::default('tender_approval_request_body'),'Old form keeps approval body inherited');
check(Store::read($pdo,'tender_approval_request_subject','',22)==='Freigabe erforderlich: Ausschreibung {tender.title}','Approval default for other tenant');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>$admin->save(1,0,2,2,$base),DomainException::class);
check(Store::set($pdo,22)['revision']===2,'Denied writes cannot modify revision');
check($pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='tender_final_documents_mail_body'")->fetchColumn()===$json,'Original global evidence untouched');
$defaults=Store::submissionDefaults($pdo,22,['title'=>'Tender & long name']);check($defaults['subject']==='Ergebnisdokumente: Tender & long name','Submission prefill');check(str_contains($defaults['body'],'{download.url}') && str_contains($defaults['body'],'{download.expires_at}'),'Submission template keeps the approved download-link variables');
echo "Tenant mail template migration, isolation, inheritance, concurrency, live authorization and prefill tests passed.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
