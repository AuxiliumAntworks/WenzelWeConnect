<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require_once dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Tenancy\{TenantContactAuthority,TenantContactEditor,TenantContactScope,TenantDepartmentContacts,PermissionConflict};
function current_user_is_superadmin(): bool{return true;}
function contactTenantAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-contacts-20261007';
contactTenantAssert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
contactTenantAssert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Isolated socket-only server');
$preview=in_array('--preview',$argv,true);
$db='weconnect_contacts_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$denied=static function(callable $f,string $class=DomainException::class):void{try{$f();}catch(Throwable $e){contactTenantAssert($e instanceof $class,'Unexpected '.$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected rejection');};
try{
 $pdo->exec('USE `'.$db.'`');
 $ddl=[
 'CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(120) DEFAULT "",email VARCHAR(180) DEFAULT "",wenzel_contact_id INT UNSIGNED NULL,signature_text TEXT NULL)',
 'CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(80))',
 'CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id))',
 'CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(80),access_enabled TINYINT)',
 'CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id))',
 'CREATE TABLE wenzel_contact_departments(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150),sort_order INT,is_active TINYINT,order_mail_contact_id INT UNSIGNED NULL,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE wenzel_contact_areas(id INT UNSIGNED PRIMARY KEY,name VARCHAR(150),sort_order INT,is_active TINYINT)',
 'CREATE TABLE wenzel_contact_roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(150),sort_order INT,is_active TINYINT)',
 'CREATE TABLE wenzel_contacts(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,department_id INT UNSIGNED NULL,area_id INT UNSIGNED NULL,role_id INT UNSIGNED NULL,name VARCHAR(255),first_name VARCHAR(120),last_name VARCHAR(120),salutation VARCHAR(40),role_title VARCHAR(180),function_title VARCHAR(180),email VARCHAR(180),email_secondary VARCHAR(180),phone VARCHAR(100),mobile VARCHAR(100),signature_text LONGTEXT,photo_path VARCHAR(500),signature_svg_path VARCHAR(500),signature_height_mm DECIMAL(6,2),signature_offset_y_mm DECIMAL(6,2),is_sales TINYINT,is_processor TINYINT,is_active TINYINT,show_on_pdf_default TINYINT,sort_order INT,created_at DATETIME,updated_at DATETIME,deleted_at DATETIME NULL,deleted_by INT UNSIGNED NULL)',
 'CREATE TABLE tenant_internal_contacts(tenant_id INT UNSIGNED,contact_id INT UNSIGNED,PRIMARY KEY(tenant_id,contact_id))',
 'CREATE TABLE wenzel_department_leads(department_id INT UNSIGNED,contact_id INT UNSIGNED,PRIMARY KEY(department_id,contact_id))',
 'CREATE TABLE wenzel_department_lead_scopes(department_id INT UNSIGNED PRIMARY KEY)',
 'CREATE TABLE wenzel_department_area_assignment(department_id INT UNSIGNED PRIMARY KEY,area_id INT UNSIGNED)',
 'CREATE TABLE wenzel_contact_department_roles(contact_id INT UNSIGNED,department_id INT UNSIGNED,role_code VARCHAR(40),PRIMARY KEY(contact_id,department_id,role_code))',
 'CREATE TABLE wenzel_contact_area_roles(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,area_id INT UNSIGNED,contact_id INT UNSIGNED,role_code VARCHAR(40),source VARCHAR(30),sort_order INT,is_active TINYINT,created_at DATETIME,updated_at DATETIME,UNIQUE KEY(area_id,contact_id,role_code))'
 ];foreach($ddl as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/395_tenant_internal_contact_settings.sql');
 foreach([1,2] as $_)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO users(id,status) VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
 $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'superadmin','Superadmin')");
 $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3)');
 $pdo->exec("INSERT INTO permissions VALUES(1,'offers.blocks')");$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1)");
 $pdo->exec("INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(4,1,'active')");
 $pdo->exec("INSERT INTO wenzel_contact_departments VALUES(10,'Disposition',10,1,NULL,NOW(),NOW())");
 $pdo->exec("INSERT INTO wenzel_contact_areas VALUES(20,'Logistik',10,1)");
 $pdo->exec("INSERT INTO wenzel_contact_roles VALUES(30,'mailbox','Auftragsmail',10,1)");
 $authority=new TenantContactAuthority($pdo);$editor=new TenantContactEditor($pdo);$departments=new TenantDepartmentContacts($pdo);
 contactTenantAssert(count($authority->contexts(1))===2,'Sysadmin without membership');
 $denied(fn()=>$authority->require(2,2));$denied(fn()=>$authority->require(3,1));$denied(fn()=>$authority->require(4,2));
 $post=['first_name'=>'Alex','last_name'=>'Test','email'=>'wenzel@example.test','phone'=>'+43 3136 6060-12','signature_text'=>'Wenzel Signatur','department_id'=>'10','area_id'=>'20','role_id'=>'30','is_active'=>1,'show_on_pdf_default'=>1,'contact_departments_present'=>1,'contact_departments'=>['dispatcher'=>[10]]];
 $a=$editor->save(2,1,0,0,$post);$post['email']='globalmind@example.test';$post['signature_text']='Global Mind Signatur';$b=$editor->save(1,2,0,0,$post);
 contactTenantAssert($a!==$b,'Independent contact records');
 $denied(fn()=>$editor->save(1,2,$a,1,$post));$denied(fn()=>$editor->save(2,2,$b,1,$post));
 contactTenantAssert(TenantContactScope::requireContact($pdo,1,$a)['email']==='wenzel@example.test','Foreign edit cannot change Wenzel');
 $departments->saveMailbox(2,1,10,$a,$departments->version(1,10));
 $departments->saveMailbox(1,2,10,$b,$departments->version(2,10));
 $denied(fn()=>$departments->saveMailbox(1,1,10,$b,$departments->version(1,10)));
 contactTenantAssert((int)$departments->departments(1)[0]['order_mail_contact_id']===$a&&(int)$departments->departments(2)[0]['order_mail_contact_id']===$b,'Independent order mail');
 contactTenantAssert($pdo->query('SELECT order_mail_contact_id FROM wenzel_contact_departments')->fetchColumn()===null,'Legacy mailbox unchanged');
 $version=$departments->version(1,10);$departments->saveLeaders(2,1,10,20,[$a],$version);
 $denied(fn()=>$departments->saveLeaders(1,1,10,20,[],$version),PermissionConflict::class);
 $departments->saveLeaders(1,2,10,20,[$b],$departments->version(2,10));
 contactTenantAssert(array_column($departments->leaders(1)[10],'contact_id')===[$a]&&array_column($departments->leaders(2)[10],'contact_id')===[$b],'Independent leadership');
 $departments->saveLeaders(2,1,10,20,[],$departments->version(1,10));contactTenantAssert($departments->leaders(1)[10]===[],'Explicitly empty leaders');
 $pdo->exec("CREATE TRIGGER contact_audit_failure BEFORE INSERT ON tenant_contact_settings_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
 $denied(fn()=>$editor->save(1,2,$b,1,$post+['function_title'=>'Changed']),PDOException::class);
 contactTenantAssert((int)TenantContactScope::requireContact($pdo,2,$b)['revision']===1,'Audit failure rolls back contact');
 $pdo->exec('DROP TRIGGER contact_audit_failure');
 $legacy=$pdo->query('SELECT * FROM wenzel_contacts WHERE id='.(int)$a)->fetch();$legacy['id']=100;$legacy['signature_text']='Legacy contact text';
 $pdo->prepare('INSERT INTO wenzel_contacts('.implode(',',array_keys($legacy)).') VALUES('.implode(',',array_fill(0,count($legacy),'?')).')')->execute(array_values($legacy));
 $pdo->exec("UPDATE users SET wenzel_contact_id=100,signature_text='Effective Wenzel user signature' WHERE id=1");
 $pdo->exec("INSERT INTO wenzel_contact_departments VALUES(11,'Legacy Department',20,1,".(int)$a.",NOW(),NOW())");
 $pdo->exec('INSERT INTO wenzel_department_lead_scopes VALUES(11)');$pdo->exec('INSERT INTO wenzel_department_leads VALUES(11,'.(int)$a.')');
 $installer=new App\Tenancy\TenantContactInstaller($pdo);
 contactTenantAssert($installer->inspect()['unmapped']===1,'Unmapped legacy contact counted');
 $installer->prepare(1);$installer->prepare(1);
 contactTenantAssert($installer->inspect()['missing_profiles']===0&&$installer->inspect()['unmapped']===0,'Repeatable baseline adoption');
 contactTenantAssert(TenantContactScope::requireContact($pdo,1,100,false)['tenant_signature_text']==='Effective Wenzel user signature','Effective linked Wenzel signature preserved independently');
 contactTenantAssert($pdo->query('SELECT signature_text FROM wenzel_contacts WHERE id=100')->fetchColumn()==='Legacy contact text','Legacy contact contents untouched');
 $pdo->exec("UPDATE users SET signature_text='Latest legacy edit' WHERE id=1");
 $installer->prepare(1);
 contactTenantAssert(TenantContactScope::requireContact($pdo,1,100,false)['tenant_signature_text']==='Latest legacy edit','Repeat preparation adopts intervening legacy writes');
 $pdo->exec("CREATE TABLE tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json LONGTEXT,branches_json LONGTEXT,pdf_title VARCHAR(80),page_break_mode VARCHAR(20),revision INT)");
 $pdo->exec("INSERT INTO tenant_company_contacts VALUES(1,'{\"company_name\":\"Wenzel Test\",\"phone\":\"+43 1\",\"email\":\"w@example.test\"}',NULL,'','',1),(2,'{\"company_name\":\"Global Mind Test\",\"phone\":\"+49 2\",\"email\":\"g@example.test\"}',NULL,'','',1)");

 $page=(new App\Services\TenantContactSettingsPageData())->load($pdo,2,[],'contacts');
 contactTenantAssert(array_column($page['contacts'],'id')===[$b],'Full existing page data is tenant scoped');
 $denied(fn()=>(new App\Services\TenantContactSettingsPageData())->load($pdo,2,['edit'=>'contact','id'=>$a],'contacts'));
 $installer->prepare(1,true);
 contactTenantAssert(TenantContactScope::enabled($pdo),'Atomic activation');
 contactTenantAssert(TenantContactScope::forContacts($pdo,[$a])===1,'Contact-owned context');
 $denied(fn()=>TenantContactScope::forContacts($pdo,[$a,$b]));
 contactTenantAssert(App\Tenancy\TenantContactSignature::text($pdo,$a)==='Wenzel Signatur','Own Wenzel signature');
 contactTenantAssert(App\Tenancy\TenantContactSignature::text($pdo,$b)==='Global Mind Signatur','Own second signature');
 contactTenantAssert(array_column(App\Services\OfferContactRoleService::options($pdo,'mailbox',2),'id')===[$b],'Tenant options exclude foreign records');
 contactTenantAssert(array_column(App\Services\LeadMailCustomerService::internalRecipients($pdo,2),'id')===[$b],'Lead recipient catalogue excludes foreign records');
 contactTenantAssert(array_column(App\Services\CooperationAgreementService::wenzelContacts($pdo,2),'id')===[$b],'Cooperation contact catalogue is scoped');
 $encoded=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Signatur<br>{company.name}']]]]);
 $pdo->prepare('UPDATE tenant_contact_settings SET signature_text=? WHERE contact_id=?')->execute([$encoded,$b]);
 contactTenantAssert(App\Tenancy\TenantContactSignature::text($pdo,$b)==="Signatur\nGlobal Mind Test",'Editor.js signature and tenant variable rendering');
 $pdo->prepare('UPDATE tenant_contact_settings SET signature_text=? WHERE contact_id=?')->execute(['Global Mind Signatur',$b]);
 TenantContactScope::requireAsset($pdo,1,$b);$denied(fn()=>TenantContactScope::requireAsset($pdo,2,$b));$denied(fn()=>TenantContactScope::requireAsset($pdo,3,$b));

 $mail=App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo,[$b]);
 contactTenantAssert(array_keys($mail)===[$b],'Order-mail consumer uses dispatcher tenant');
 $lead=App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo,[$b]);
 contactTenantAssert(array_keys($lead)===[$b],'Leadership consumer uses dispatcher tenant');
 

 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');$denied(fn()=>$editor->save(1,2,$b,1,$post));
 $pdo->exec('INSERT INTO user_roles VALUES(1,1)');$denied(fn()=>$editor->delete(2,1,$a,1));
 // B-II-a: a globally deleted contact is no customer default in any tenant relation (bug: relations kept it).
 $pdo->exec('CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,default_processor_contact_id INT UNSIGNED NULL,default_sales_contact_id INT UNSIGNED NULL,revision INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,customer_id))');
 $pdo->prepare('INSERT INTO customer_tenant_relations VALUES(1,1,?,?,4),(2,1,NULL,?,7),(2,2,?,?,1)')->execute([$b,$a,$b,$a,$a]);
 App\Core\DatabaseSchema::forget($pdo);
 $editor->delete(1,2,$b,1);contactTenantAssert(!empty(TenantContactScope::requireContact($pdo,2,$b,false)['deleted_at']),'Scoped soft delete');
 $relations=$pdo->query('SELECT tenant_id,customer_id,default_processor_contact_id p,default_sales_contact_id s,revision FROM customer_tenant_relations ORDER BY tenant_id,customer_id')->fetchAll(PDO::FETCH_ASSOC);
 contactTenantAssert(array_map(static fn($r)=>array_map('intval',$r),$relations)===[['tenant_id'=>1,'customer_id'=>1,'p'=>0,'s'=>$a,'revision'=>4],['tenant_id'=>2,'customer_id'=>1,'p'=>0,'s'=>0,'revision'=>7],['tenant_id'=>2,'customer_id'=>2,'p'=>$a,'s'=>$a,'revision'=>1]],'Deleted contact cleared in all relations, others and revision kept: '.json_encode($relations));
 contactTenantAssert((int)$departments->departments(1)[0]['order_mail_contact_id']===$a,'Other tenant survives delete');
 $newDepartment=App\Services\ContactDepartmentSettingsService::save($pdo,['name'=>'Neue globale Abteilung','sort_order'=>100,'is_active'=>1],'departments',1,1);
 contactTenantAssert($newDepartment>11,'Global department creation uses real insert ID');
 contactTenantAssert(in_array($newDepartment,array_column($departments->departments(2),'id'),true),'Global department visible for other tenant');
 echo "Contact settings MariaDB: repeatable DDL, isolated records/signatures/mailboxes/leaders, membership, Sysadmin, inactive account, role revocation, concurrency and audit rollback passed\n";
 if($preview){
  $pdo->exec('UPDATE wenzel_contacts SET is_active=1,deleted_at=NULL,deleted_by=NULL');
  file_put_contents('/private/tmp/weconnect-contact-tenancy-20261007/preview-db',$db);
  echo "Synthetic preview database retained locally\n";
 }
}finally{if(!$preview)$pdo->exec('DROP DATABASE `'.$db.'`');}

