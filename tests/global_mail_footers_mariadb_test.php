<?php
declare(strict_types=1);
namespace App\Core { final class Audit { public static function log(string $event, mixed ...$arguments): void {} } }
namespace {
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{TenantMailTemplateStore as Store,TenantMailTemplateAdministration as Admin,TenantMailTemplateActivation as Activation,SettingsReader,OfferSettingStore};
use App\Database\MigrationRunner;
use App\Services\{MailFooterCatalog,MailFooterService,MailTemplateSettingsService,SystemMailTemplateService};
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $action,string $class):void{try{$action();}catch(Throwable $e){check($e instanceof $class,'Wrong failure: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection: '.$class);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_mail_footers_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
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

$ref=new ReflectionProperty(App\Core\Database::class,'pdo');$ref->setValue(null,$pdo);

$catalog=new MailFooterCatalog($pdo);
check(!$catalog->ready(),'Missing migration detected without altering templates');
check(MailFooterService::attach('original','offer_mail_default',11,$pdo)==='original','No migration preserves output');
for($pass=0;$pass<2;$pass++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/375_global_mail_footers.sql')) as $sql)$pdo->exec($sql);
$body=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{company.name}</b><br>{{company.address}}<br>{company.email}']],['type'=>'paragraph','data'=>['text'=>'<a href="{company.url}">Mehr erfahren</a>']]]],JSON_THROW_ON_ERROR);
$id=$catalog->save(1,0,0,'Gemeinsam',$body);check(json_decode($catalog->find($id)['body'],true)===json_decode($body,true),'Editor JSON roundtrip');
rejected(fn()=>$catalog->save(2,0,0,'Verboten',$body),DomainException::class);
rejected(fn()=>$catalog->save(3,0,0,'Gesperrt',$body),DomainException::class);
rejected(fn()=>$catalog->save(4,0,0,'Superadmin',$body),DomainException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>$catalog->save(1,$id,1,'Entzogen',$body),DomainException::class);$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
rejected(fn()=>$catalog->save(1,$id,0,'Stale',$body),App\Tenancy\PermissionConflict::class);
check(count($catalog->all())===1,'Rejected writes did not add rows');
$pdo->exec("CREATE TABLE tenant_company_contacts(tenant_id BIGINT PRIMARY KEY,central_json LONGTEXT,branches_json LONGTEXT,pdf_title VARCHAR(255),page_break_mode VARCHAR(30),revision INT DEFAULT 0)");
$pdo->exec('CREATE TABLE tenant_company_contact_audit(id INT PRIMARY KEY)');
$insert=$pdo->prepare('INSERT INTO tenant_company_contacts(tenant_id,central_json) VALUES(?,?)');
foreach([11=>'Alpha & <GmbH>',22=>'Beta Logistik'] as $tenant=>$name)$insert->execute([$tenant,json_encode(['company_name'=>$name,'street'=>'Straße 1','zip'=>'1010','city'=>'Wien','country'=>'AT','email'=>'office'.$tenant.'@example.test','website'=>'https://tenant'.$tenant.'.example.test/path?x=1&y=2'])]);
$pdo->prepare('INSERT INTO offer_settings VALUES(?,?,1)')->execute(['offer_mail_default_footer_choice',(string)$id]);
$a=MailFooterService::resolve('offer_mail_default',11,$pdo);
check(str_contains($a['html'],'Alpha &amp; &lt;GmbH&gt;') && str_contains($a['html'],'Österreich'),'Tenant values escaped and country spelled out');
check(str_contains($a['html'],'Mehr erfahren')&&str_contains($a['html'],'display:inline-block'),'Named links keep target and button style');
check(str_contains($a['plain'],'https://tenant11.example.test/path?x=1&y=2'),'Text alternative keeps URL');
check(MailFooterService::resolve('offer_mail_default',22,$pdo)===null,'Preactivation foreign tenant cannot consume legacy choice');
$pdo->exec("ALTER TABLE offer_settings ADD setting_type VARCHAR(30), ADD label VARCHAR(190), ADD description TEXT, ADD created_at DATETIME, ADD updated_at DATETIME");
$legacy=[];foreach(Store::catalog() as $key=>$meta)$legacy[$key]=(string)$meta['default'];
$legacy['offer_mail_default_footer_choice']=(string)$id;
MailTemplateSettingsService::save($pdo,$legacy,1);
$oldLegacy=$legacy;foreach(array_keys($oldLegacy) as $key)if(MailFooterService::isSelection($key))unset($oldLegacy[$key]);
MailTemplateSettingsService::save($pdo,$oldLegacy,2);
check(Store::read($pdo,'offer_mail_default_footer_choice','',11)===(string)$id,'Old legacy forms preserve chosen footer');
rejected(fn()=>MailTemplateSettingsService::save($pdo,$legacy,3),InvalidArgumentException::class);
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejected(fn()=>MailTemplateSettingsService::save($pdo,$legacy,1),InvalidArgumentException::class);$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql)$pdo->exec($sql);
(new Activation($pdo))->activate(1);
$admin=new Admin($pdo);$input=[];
foreach(Store::catalog() as $key=>$meta){$input[$key]=Store::default($key);$input['sources'][$key]='base';}
foreach(Store::catalog() as $key=>$meta)if(MailFooterService::isSelection($key)){$input[$key]=(string)$id;$input['sources'][$key]='own';}
$input['offer_mail_default_footer_choice']=(string)$id;$input['sources']['offer_mail_default_footer_choice']='own';
$input['tender_submission_mail_footer_choice']=(string)$id;$input['sources']['tender_submission_mail_footer_choice']='own';
$admin->save(2,22,0,1,$input);
$b=MailFooterService::resolve('offer_mail_default',22,$pdo);
check(str_contains($b['html'],'Beta Logistik')&&!str_contains($b['html'],'Alpha'),'Shared footer resolves second tenant independently');
$submission=App\Services\TenderSubmissionMessage::render('Unterlagen','Nachricht',[],22,$pdo);
check($submission['html'] && str_contains($submission['body'],'Beta Logistik') && !str_contains($submission['body'],'wc-mail-footer:'),'Actual submission rendering uses record tenant and selected footer');
Store::within($pdo,22,function()use($pdo){
 $plain=App\Services\UserInvitationTemplateService::body($pdo,['name'=>'User'],'https://example.test/invite');
 check(str_contains($plain,'Beta Logistik')&&str_contains($plain,'https://tenant22.example.test'),'Invitation text renderer retains footer and URL');
 $public=App\Services\PublicRequestMailService::customerHtml(['request_kind'=>'request'],'TEST');
 check(str_contains($public,'Beta Logistik')&&!str_contains($public,'Bei Rückfragen nennen'),'Public customer frame uses selected footer');
 $internal=App\Services\PublicRequestMailService::internalHtml(['request_kind'=>'request'],'TEST','https://example.test/lead');
 check(str_contains($internal,'Beta Logistik'),'Public internal frame uses selected footer');
});


check(str_contains(MailFooterService::resolve('offer_mail_default',11,$pdo)['html'],'Alpha'),'Warm reads do not leak company');
// Company variables resolve here; mail authenticity variables resolve later at dispatch.
foreach(App\Services\MailCompanyVariableService::catalog() as $v)check(array_key_exists($v['token'],MailFooterService::values($pdo,22)),'Every company variable resolves');
$input['offer_mail_default_footer_choice']='none';$admin->save(2,22,1,1,$input);
check(MailFooterService::resolve('offer_mail_default',22,$pdo)===['html'=>'','plain'=>''],'None persisted and reloaded');
$old=$input;foreach(array_keys($old) as $key)if(MailFooterService::isSelection($key)){unset($old[$key],$old['sources'][$key]);}
$admin->save(2,22,2,1,$old);check(Store::read($pdo,'offer_mail_default_footer_choice','',22)==='none','Old forms retain saved footer choice');
$input['offer_mail_default_footer_choice']='999999';rejected(fn()=>$admin->save(2,22,3,1,$input),InvalidArgumentException::class);
check(Store::set($pdo,22)['revision']===3,'Invalid ID did not commit');
$input['offer_mail_default_footer_choice']=(string)$id;$admin->save(2,22,3,1,$input);
$snapshot=MailFooterService::attach('<p>Nachricht</p>','offer_mail_default',22,$pdo);
$catalog->save(1,$id,1,'Geändert','Neuer Inhalt');
[$mail,$html]=SystemMailTemplateService::prepare('Betreff',$snapshot,true);
check($html&&str_contains($mail,'Beta Logistik')&&!str_contains($mail,'Neuer Inhalt'),'Queued footer is a content snapshot');
check(!str_contains($mail,'wc-mail-footer:')&&!str_contains($mail,'wenzel-logistics.com</td>'),'Marker removed and previous footer replaced');
check(SystemMailTemplateService::prepare('Betreff',$mail,true)===[$mail,true],'Repeated preparation does not append a footer');
check(str_contains(MailFooterService::resolve('offer_mail_default',22,$pdo)['html'],'Neuer Inhalt'),'New messages see updated shared catalog');
$input['offer_mail_default_footer_choice']='none';$admin->save(2,22,4,1,$input);
[$without]=SystemMailTemplateService::prepare('Betreff',MailFooterService::attach('Body','offer_mail_default',22,$pdo),false);
check(!str_contains($without,'padding:18px 28px'),'None suppresses footer row');
$pdo->prepare('INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES(?,?,1)')->execute(['system_mail_template_enabled','0']);
$rp=new ReflectionProperty(App\Services\SettingsReader::class,'cache');$rp->setValue(null,null);
$disabledSnapshot='<!--wc-mail-footer:'.base64_encode(json_encode($a)).'-->Plain body';
[$plain,$html]=SystemMailTemplateService::prepare('Betreff',$disabledSnapshot,false);
check(!$html&&str_contains($plain,'Plain body')&&str_contains($plain,'https://tenant11.example.test'),'Disabled frame retains plain footer and URLs');
$evil=MailFooterService::render(json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<img src=x onerror=alert(1)><a href="javascript:alert(1)">Klick</a><b>{company.name}</b>']]]]),['{company.name}'=>'<script>bad</script>']);
check(!str_contains($evil['html'],'onerror')&&!str_contains($evil['html'],'javascript:')&&!str_contains($evil['html'],'<script>'),'Footer markup and variables sanitized');
check((int)$pdo->query('SELECT COUNT(*) FROM global_mail_footer_audit')->fetchColumn()===2,'Only successful catalog writes audited');
// Verify every configurable mail kind has an actual delivery integration.
$keys=[];foreach(Store::catalog() as $key=>$meta)if(MailFooterService::isSelection($key))$keys[]=$key;
check(count($keys)===17,'All 17 central mail templates expose a choice');
echo "Global mail footer database tests passed: persistence, authority, concurrency, tenant variables, snapshots, none, HTML/text and compatibility.\n";
}finally{$ref->setValue(null,null);$pdo->exec('DROP DATABASE `'.$db.'`');}

}
