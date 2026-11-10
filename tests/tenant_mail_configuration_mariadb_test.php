<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{TenantMailTemplateStore as Store,TenantMailTemplateAdministration as Admin,TenantMailTemplateActivation as Activation,SettingsReader,OfferSettingStore};
use App\Database\MigrationRunner;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $action,string $class):void{try{$action();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$class);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mail-settings-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_mail_configuration_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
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
check(Store::read($pdo,'public_request_order_internal_to','',22)==='','Recipient defaults cannot leak');
check(Store::tenant($pdo)===11,'Worker context restored after callback');
$admin=new Admin($pdo);check(count($admin->contexts(1))===4,'Sysadmin all tenants plus base, no memberships');check(count($admin->contexts(2))===1,'Member limited to own tenant');$admin->authorize(1,33);$admin->authorize(4,22);rejected(fn()=>$admin->authorize(4,11),DomainException::class);rejected(fn()=>$admin->authorize(2,11),DomainException::class);rejected(fn()=>$admin->authorize(3,11),DomainException::class);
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

$pdo->exec("ALTER TABLE app_tenants ADD entry_domain VARCHAR(190) NOT NULL DEFAULT 'example.test'");
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id BIGINT UNSIGNED PRIMARY KEY,values_json LONGTEXT,smtp_password_encrypted TEXT NULL,revision INT NOT NULL DEFAULT 0)');
$pdo->exec('CREATE TABLE tenant_operation_permissions(user_id INT,tenant_id BIGINT UNSIGNED,area VARCHAR(30),can_write TINYINT)');
$pdo->exec('CREATE TABLE tenant_operation_audit(id INT AUTO_INCREMENT PRIMARY KEY,tenant_id BIGINT UNSIGNED,area VARCHAR(30),actor_id INT,before_values LONGTEXT,after_values LONGTEXT,reason TEXT,occurred_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
$oauthSql=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-mail-m365-connections.sql');
$oauthSql=str_replace('tenant_id INT UNSIGNED','tenant_id BIGINT UNSIGNED',$oauthSql);
foreach(MigrationRunner::splitStatements($oauthSql) as $sql)$pdo->exec($sql);
foreach([11] as $id){$v=App\Tenancy\TenantMailCatalog::defaults();$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$id,json_encode($v)]);}
for($pass=0;$pass<2;$pass++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/380_tenant_mail_configuration.sql')) as $sql)$pdo->exec($sql);
$_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));$_ENV['APP_ENV']='local';
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['offer_mail_signature_text','Wenzel original {company.name}']);
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['public_request_internal_to','legacy@example.test']);
$activationConfig=new App\Services\TenantMailConfigurationActivation($pdo);
check($activationConfig->inspect()['can_activate'],'Matched profiles ready');
rejected(fn()=>$activationConfig->activate(2),DomainException::class);
$activationConfig->activate(1);check(!$activationConfig->activate(1)['changed'],'Configuration activation repeatable');
check(SettingsReader::offer($pdo,'public_request_internal_to','',22)==='','Legacy recipient never inherited');
check(SettingsReader::offer($pdo,'public_request_internal_to','',11)==='legacy@example.test','Legacy owner fallback imported');
$configuration=new App\Services\TenantMailConfigurationAdministration($pdo);
check(count($configuration->contexts(1))===4,'Sysadmin without membership all config scopes');
check(count($configuration->contexts(2))===1,'Member only own config');
check(SettingsReader::offer($pdo,'offer_mail_signature_text','')==='Wenzel original {company.name}','Legacy current configuration');
check(SettingsReader::offer($pdo,'offer_mail_signature_text','',22)==='','Other tenant no Wenzel signature');
$make=function(int $actor,int $tenant)use($configuration){$p=$configuration->load($actor,$tenant);$in=$p['values'];foreach(App\Services\TenantMailConfiguration::DEFAULTS as $key=>$value){$in['sources'][$key]='own';if((str_ends_with($key,'_enabled')||$key==='offer_mail_test_mode')&&$in[$key]==='0')unset($in[$key]);}return [$p,$in];};
// New tenants must be editable without pre-seeding an operational mail profile.
check($pdo->query('SELECT COUNT(*) FROM tenant_mail_settings WHERE tenant_id IN (22,33)')->fetchColumn()===0,'Loading new tenants does not create profiles');
[$p,$in]=$make(2,22);$in['offer_mail_transport']='php_mail';$in['offer_mail_from_email']='unauthorized@example.test';
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
check($pdo->query('SELECT COUNT(*) FROM tenant_mail_settings WHERE tenant_id=22')->fetchColumn()===0,'Denied initial technical edit creates no profile');
[$p,$in]=$make(2,22);$in['offer_mail_from_email']='invalid-address';$in['offer_mail_signature_text']='Must roll back';
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),InvalidArgumentException::class);
check($pdo->query('SELECT COUNT(*) FROM tenant_mail_settings WHERE tenant_id=22')->fetchColumn()===0,'Invalid initial profile rolls back');
check($configuration->load(2,22)['revision']===0,'Invalid initial profile rolls back configuration');
[$p,$in]=$make(2,22);$in['offer_mail_signature_text']='Tenant 22';
$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
check(SettingsReader::offer($pdo,'offer_mail_signature_text','',22)==='Tenant 22','Save/reload own signature');
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),App\Tenancy\PermissionConflict::class);
[$b,$baseInput]=$make(1,0);$baseInput['offer_mail_signature_text']='Shared signature';$configuration->save(1,0,$b['revision'],$b['base_revision'],$b['profile_revision'],$baseInput);
check(SettingsReader::offer($pdo,'offer_mail_signature_text','',22)==='Tenant 22','Own survives base edit');
[$p,$in]=$make(2,22);$in['sources']['offer_mail_signature_text']='base';$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
check(SettingsReader::offer($pdo,'offer_mail_signature_text','',22)==='Shared signature','Inheritance restored');
check(SettingsReader::offer($pdo,'offer_mail_signature_text','',11)==='Wenzel original {company.name}','Wenzel isolated');
[$p,$in]=$make(2,22);
$in['offer_mail_from_name']='Member Sender';$in['offer_mail_from_email']='member@example.test';
$in['offer_mail_reply_to_email']='reply@example.test';$in['offer_mail_archive_bcc']='archive@example.test';
check(!$p['credentials'],'Member has no technical profile grant');
$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
foreach(App\Services\TenantMailConfiguration::GENERAL_PROFILE_FIELDS as $key)check(SettingsReader::offer($pdo,$key,'',22)===$in[$key],'General field saved and reloaded without extra grant: '.$key);
check(SettingsReader::offer($pdo,'offer_mail_transport','',22)==='disabled','General first save retains neutral disabled transport');
check($pdo->query('SELECT smtp_password_encrypted FROM tenant_mail_settings WHERE tenant_id=22')->fetchColumn()===null,'Initial profile receives no foreign secret');
check(SettingsReader::offer($pdo,'offer_mail_from_email','',11)==='','General edit cannot alter another tenant');
rejected(fn()=>$configuration->save(2,11,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),App\Tenancy\PermissionConflict::class);
$tenant=22;$panel=$configuration->load(2,22);$contexts=[];$error='';
ob_start();require dirname(__DIR__).'/app/Views/settings/mail-context.php';ob_end_clean();
foreach(App\Services\TenantMailConfiguration::GENERAL_PROFILE_FIELDS as $key)check(!str_contains($fieldAttributes($key),'disabled'),'General field enabled in view: '.$key);
check(str_contains($fieldAttributes('offer_mail_transport'),'disabled'),'Technical transport stays disabled in view');
check(str_contains($fieldAttributes('offer_mail_m365_client_secret'),'disabled'),'Secret stays disabled in view');
foreach(['offer_mail_transport'=>'php_mail','offer_mail_smtp_host'=>'smtp.example.test','offer_mail_m365_client_secret'=>'unauthorized','offer_mail_smtp_password'=>'unauthorized'] as $key=>$value){
    [$p,$in]=$make(2,22);$in[$key]=$value;$in['offer_mail_from_name']='Must roll back';
    rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
    check(SettingsReader::offer($pdo,'offer_mail_from_name','',22)==='Member Sender','Mixed technical and general change rolled back');
}
[$p,$in]=$make(2,22);$in['offer_mail_transport']='php_mail';
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
check($configuration->load(2,22)['revision']===$p['revision'],'Failed profile and policy write atomic');
[$p,$in]=$make(1,22);$in['offer_mail_from_name']='Tenant 22 Sender';$in['offer_mail_from_email']='tenant22@example.test';$in['offer_mail_transport']='php_mail';$in['offer_mail_m365_client_secret']='Synthetic secret';
$configuration->save(1,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
check(SettingsReader::offer($pdo,'offer_mail_from_email','',22)==='tenant22@example.test','Own sender');
check(SettingsReader::offer($pdo,'offer_mail_from_email','',11)==='','Other sender unchanged');
$connectionBefore=$pdo->query('SELECT client_secret_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=22')->fetchColumn();
$pdo->exec("UPDATE tenant_mail_m365_connections SET access_token_encrypted='synthetic-old-token',refresh_token_encrypted='synthetic-old-refresh',connected_email='tenant22@example.test' WHERE tenant_id=22");
[$p,$in]=$make(2,22);$in['offer_mail_from_email']='changed@example.test';
$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
$connection=$pdo->query('SELECT * FROM tenant_mail_m365_connections WHERE tenant_id=22')->fetch();
check($connection['access_token_encrypted']===null&&$connection['refresh_token_encrypted']===null&&$connection['connected_email']===null,'Sender change invalidates old mailbox binding');
check($connection['client_secret_encrypted']===$connectionBefore,'General edit cannot replace client secret');
check($pdo->query("SELECT COUNT(*) FROM tenant_operation_audit WHERE actor_id=2 AND tenant_id=22 AND reason='Allgemeine Absender- und Antwortfelder bearbeitet'")->fetchColumn()>=2,'General edits audited with actual actor');

[$p,$in]=$make(2,22);$in['offer_mail_from_name']='Locked actor edit';
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
rejected(fn()=>$configuration->load(2,22),DomainException::class);$pdo->exec("UPDATE users SET status='active' WHERE id=2");
[$p,$in]=$make(2,22);$in['offer_mail_from_name']='Revoked member edit';$pdo->exec("UPDATE user_tenant_memberships SET status='inactive' WHERE user_id=2");
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2");
[$p,$in]=$make(2,22);$in['offer_mail_archive_bcc']='revoked@example.test';
$pdo->exec('DELETE FROM user_roles WHERE user_id=2');
rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),DomainException::class);
$pdo->exec('INSERT INTO user_roles VALUES(2,2)');
check(SettingsReader::offer($pdo,'offer_mail_from_name','',22)==='Tenant 22 Sender','Revoked actor cannot change general profile');
$prepared=App\Tenancy\TenantMailDelivery::prepare($pdo,22,new App\Services\MailMessage('customer@example.test','Subject','Body','','','user@example.test'),true);
check($prepared['message']->fromEmail==='changed@example.test'&&$prepared['message']->replyTo==='user@example.test'&&$prepared['message']->tenantId===22,'Prepared mail envelope bound to tenant, manual reply preserved');
rejected(fn()=>App\Tenancy\TenantMailDelivery::send($pdo,22,$prepared['message']),RuntimeException::class);
rejected(fn()=>(new App\Tenancy\TenantM365Connection($pdo))->disconnect(22,2,$configuration->load(2,22)['profile_revision']),DomainException::class);
[$p,$in]=$make(1,33);$in['offer_mail_from_email']='new-sysadmin@example.test';$in['offer_mail_transport']='php_mail';$in['offer_mail_m365_client_secret']='Synthetic initial secret';
check($p['credentials'],'Sysadmin may configure a new tenant without membership');
$configuration->save(1,33,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
$created=$configuration->load(1,33);
check($created['values']['offer_mail_from_email']==='new-sysadmin@example.test'&&$created['values']['offer_mail_transport']==='php_mail','Initial technical profile saves and reloads');
check((new App\Tenancy\TenantM365Connection($pdo))->status(33)['has_client_secret'],'Initial technical secret belongs to new tenant');
rejected(fn()=>$configuration->save(1,33,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),App\Tenancy\PermissionConflict::class);
check(SettingsReader::offer($pdo,'offer_mail_from_email','',22)==='changed@example.test','New technical profile does not affect another tenant');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
rejected(fn()=>$configuration->save(1,0,$b['revision'],$b['base_revision'],$b['profile_revision'],$baseInput),DomainException::class);
$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
// Mailtester addresses persist separately in the selected tenant, never as inherited recipients.
[$testPanel,$testInput]=$make(2,22);
$testInput['offer_mail_test_to']='  tester22@example.test  ';$testInput['offer_mail_test_reply_to']='reply22@example.test';
$configuration->save(2,22,$testPanel['revision'],$testPanel['base_revision'],$testPanel['profile_revision'],$testInput);
$loaded=$configuration->load(2,22);
check(($loaded['values']['offer_mail_test_to']??null)==='tester22@example.test','Test recipient saved and reloaded');
check(($loaded['values']['offer_mail_test_reply_to']??null)==='reply22@example.test','Test Reply-To saved and reloaded');
check($loaded['profile_revision']===$testPanel['profile_revision'],'Test addresses do not modify transport credentials or revision');
check(!isset($configuration->load(1,11)['values']['offer_mail_test_to']),'Test address cannot cross tenant boundary');
rejected(fn()=>$configuration->save(2,22,$testPanel['revision'],$testPanel['base_revision'],$testPanel['profile_revision'],$testInput),App\Tenancy\PermissionConflict::class);
foreach(['bad-address',"safe@example.test\r\nBcc: other@example.test",['unexpected-array']] as $bad){
 [$p,$in]=$make(2,22);$in['offer_mail_test_reply_to']=$bad;$in['offer_mail_signature_text']='Must not be saved';
 rejected(fn()=>$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in),InvalidArgumentException::class);
 check($configuration->load(2,22)['revision']===$p['revision'],'Invalid test address rolls back complete settings');
}
[$p,$in]=$make(2,22);unset($in['offer_mail_test_to'],$in['offer_mail_test_reply_to']);
$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
check($configuration->load(2,22)['values']['offer_mail_test_to']==='tester22@example.test','Older forms omitting test addresses preserve stored values');
[$p,$in]=$make(1,0);$in['offer_mail_test_to']='base-only@example.test';$in['offer_mail_test_reply_to']='base-reply@example.test';
$configuration->save(1,0,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
check(!isset($configuration->load(1,33)['values']['offer_mail_test_to']),'Shared settings never become another tenant test recipient');
[$p,$in]=$make(2,22);$in['offer_mail_test_to']='';$in['offer_mail_test_reply_to']='';
$configuration->save(2,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
$snapshot=App\Services\SettingsSnapshot::fromValues($configuration->load(2,22)['values']);
check($snapshot->get('offer_mail_test_to','actor@example.test')===''&&$snapshot->get('offer_mail_test_reply_to','fixed@example.test')==='','Explicit empty test addresses survive reload without fallback');
check($pdo->query('SELECT COUNT(*) FROM tenant_mail_test_log')->fetchColumn()===0,'Saving test addresses never sends or logs a test mail');
require __DIR__.'/support/tenant_mail_header_logo_cases.php';
require __DIR__.'/support/tenant_mail_dark_bar_logo_cases.php';
echo "Mail configuration: inheritance, isolated transport, atomic save, versions, live permissions, activation, local send block passed.\n";

rejected(fn()=>(new App\Tenancy\TenantM365Connection($pdo))->disconnect(22,2,$configuration->load(2,22)['profile_revision']),DomainException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>$admin->save(1,0,2,2,$base),DomainException::class);
check(Store::set($pdo,22)['revision']===2,'Denied writes cannot modify revision');
check($pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='tender_final_documents_mail_body'")->fetchColumn()===$json,'Original global evidence untouched');
$defaults=Store::submissionDefaults($pdo,22,['title'=>'Tender & long name']);check($defaults['subject']==='Ergebnisdokumente: Tender & long name','Submission prefill');check(str_contains($defaults['body'],'{download.url}') && str_contains($defaults['body'],'{download.expires_at}'),'Submission template keeps the approved download-link variables');
echo "Tenant mail template migration, isolation, inheritance, concurrency, live authorization and prefill tests passed.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
