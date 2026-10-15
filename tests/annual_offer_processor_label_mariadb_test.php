<?php
declare(strict_types=1);
// Run only against the existing socket-only synthetic instance, never application data.
require dirname(__DIR__).'/vendor/autoload.php';

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid
    || trim((string)file_get_contents($runtime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required');
}
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir']) !== realpath($runtime.'/data') || (int)$server['socket_only'] !== 1 || $server['events'] !== 'OFF') {
    throw new RuntimeException('Wrong local server');
}

$db='test_pdf_template_layout_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
function check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function rejects(callable $f,string $message):void{try{$f();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict $e){return;}throw new RuntimeException($message);}
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(30));CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(60),name VARCHAR(60));CREATE TABLE user_roles(user_id INT,role_id INT);CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(60));CREATE TABLE role_permissions(role_id INT,permission_id INT);
 CREATE TABLE app_tenants(id INT PRIMARY KEY,name VARCHAR(100),access_enabled INT);CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(30));
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(30),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id));
 CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),group_code VARCHAR(100),block_type VARCHAR(100));INSERT INTO offer_blocks VALUES(1,'cover.customer','cover','cover'),(2,'intro.signature','intro','intro_text');
 CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),is_active INT,is_default INT,pdf_layout_key VARCHAR(20),updated_at DATETIME);
 CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(190),entity_type VARCHAR(190),entity_id VARCHAR(190),new_data LONGTEXT,created_at DATETIME);
 INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'blocked'),(4,'active');INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor');INSERT INTO user_roles VALUES(1,1),(2,2),(3,1);INSERT INTO permissions VALUES(1,'offers.blocks');INSERT INTO role_permissions VALUES(2,1);
 INSERT INTO app_tenants VALUES(1,'Eigen',1),(2,'Fremd',1);INSERT INTO user_tenant_memberships VALUES(2,1,'active');
 INSERT INTO offer_templates VALUES(11,'Jahresofferte',1,0,'annual',NOW()),(12,'Tagespreisofferte',1,0,'daily',NOW()),(13,'Standardangebot',1,1,NULL,NOW()),(14,'Fremde Vorlage',1,0,NULL,NOW());
 INSERT INTO tenant_offer_resources VALUES('template',11,1),('template',12,1),('template',13,1),('template',14,2)");

 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/417_offer_pdf_template_layout.sql'));
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/419_offer_cover_position_layout.sql'));
 $pdo->exec("ALTER TABLE app_tenants ADD code VARCHAR(20);UPDATE app_tenants SET code='wenzel' WHERE id=1");
 $pdo->exec("INSERT INTO offer_blocks VALUES(3,'wenzel.contact_group','contact_group','contact_group'); ALTER TABLE offer_templates ADD pdf_contact_blocks_mode VARCHAR(10) NULL");
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily' WHERE id=14; INSERT INTO offer_templates(id,name,is_active,is_default,pdf_layout_key,updated_at,pdf_contact_blocks_mode) VALUES(15,'Eigene Entscheidung',1,0,'daily',NOW(),'show'),(16,'Ohne Eigentümer',1,0,'daily',NOW(),NULL); INSERT INTO tenant_offer_resources VALUES('template',15,1)");
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/428_daily_offer_company_section.sql'));

 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/432_offer_sales_order_mail_default.sql'));
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/433_offer_contact_pdf_defaults.sql'));
 $settings=new App\Services\OfferPdfTemplateSettings($pdo);
 $visibility=App\Services\OfferPdfContactVisibility::class;
 $defaultsGet=fn(int $id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.$id)->fetch();
 $want=['processor'=>1,'sales'=>0,'dispatcher'=>0,'area_lead'=>0,'dispatcher_mail'=>0,'cover_roles'=>1];
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(12)['pdf_contact_defaults_json'])===$want,'Daily contact defaults seed');
 check($defaultsGet(11)['pdf_contact_defaults_json']===null && $defaultsGet(14)['pdf_contact_defaults_json']===null,'Other template changed');
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/440_annual_offer_processor_label.sql');
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='annual' WHERE id IN (14,15,16); UPDATE offer_templates SET pdf_contact_defaults_json='{\"processor_label\":\"Eigene Beschriftung\"}' WHERE id=15");
 $pdo->exec($migration);$pdo->exec($migration);
 $label='Zuständige Kontaktperson für dieses Angebot';
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(11)['pdf_contact_defaults_json'])===['processor_label'=>$label],'Annual label seed');
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(12)['pdf_contact_defaults_json'])===$want,'Daily changed by annual seed');
 check($defaultsGet(14)['pdf_contact_defaults_json']===null && $defaultsGet(16)['pdf_contact_defaults_json']===null,'Foreign/unowned template seeded');
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(15)['pdf_contact_defaults_json'])['processor_label']==='Eigene Beschriftung','Explicit label overwritten');
 $settings->save(1,1,11,'inherit',$settings::revision($defaultsGet(11)),contactDefaults:['sales'=>1]);
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(11)['pdf_contact_defaults_json'])['processor_label']===$label,'Old form erased label');
 $settings->save(2,1,11,'inherit',$settings::revision($defaultsGet(11)),contactDefaults:['processor_label'=>'Eigene Kontaktperson']);
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(11)['pdf_contact_defaults_json'])['processor_label']==='Eigene Kontaktperson','Label save/reload');
 rejects(fn()=>$settings->save(3,1,11,'inherit',$settings::revision($defaultsGet(11)),contactDefaults:['processor_label'=>'No']),'Blocked label update');
 rejects(fn()=>$settings->save(2,1,14,'inherit',$settings::revision($defaultsGet(14)),contactDefaults:['processor_label'=>'No']),'Foreign label update');
 $settings->save(1,1,11,'inherit',$settings::revision($defaultsGet(11)),contactDefaults:['processor_label'=>'']);
 $pdo->exec($migration);
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(11)['pdf_contact_defaults_json'])['processor_label']==='','Explicit empty label overwritten');
 $pdo->exec("UPDATE offer_templates SET pdf_layout_key='daily' WHERE id IN (14,15,16)");
 $rev=$settings::revision($defaultsGet(12));
 $saved=$settings->save(1,1,12,'inherit',$rev,contactDefaults:['processor'=>'0','sales'=>'1','dispatcher'=>'','area_lead'=>'','dispatcher_mail'=>'1']);
 check($settings::revision($saved)===$settings::revision($defaultsGet(12)),'Defaults response revision');
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/433_offer_contact_pdf_defaults.sql'));
 check(App\Services\OfferContactPdfDefaults::values($defaultsGet(12)['pdf_contact_defaults_json'])===['processor'=>0,'sales'=>1,'dispatcher_mail'=>1],'Defaults repetition reset selection');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$rev,contactDefaults:$want),'Stale defaults accepted');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$settings::revision($defaultsGet(12)),contactDefaults:['sales'=>3]),'Invalid defaults accepted');
 rejects(fn()=>$settings->save(3,1,12,'inherit',$settings::revision($defaultsGet(12)),contactDefaults:$want),'Blocked defaults save');
 rejects(fn()=>$settings->save(2,1,14,'inherit',$settings::revision($defaultsGet(14)),contactDefaults:$want),'Foreign defaults save');
 $settings->save(2,1,12,'inherit',$settings::revision($defaultsGet(12)),contactDefaults:$want);
 $audits=$pdo->query('SELECT new_data FROM audit_logs')->fetchAll(PDO::FETCH_COLUMN);
 check(count(array_filter($audits,fn($raw)=>json_decode($raw,true)['contact_defaults_after']??false))>0,'Defaults audit missing');

 $get=fn(int $id)=>$pdo->query('SELECT * FROM offer_templates WHERE id='.$id)->fetch();
 check((int)$get(12)['pdf_sales_order_mail_default']===1,'Daily default not seeded');
 check($get(12)['pdf_sales_order_mail_position']==='cover' && $get(11)['pdf_sales_order_mail_position']==='booking','Position seeds');
 check((int)$get(11)['pdf_sales_order_mail_default']===0,'Annual default not seeded');
 check($get(14)['pdf_sales_order_mail_default']===null,'Foreign template seed');
 $settings->save(1,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,null,'booking');
 check($get(12)['pdf_sales_order_mail_position']==='booking','Position save');
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/432_offer_sales_order_mail_default.sql'));
 check($get(12)['pdf_sales_order_mail_position']==='booking','Position reset on repeat');
 $settings->save(1,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,null,'cover');
 $salesRevision=$settings::revision($get(12));
 $saved=$settings->save(1,1,12,'inherit',$salesRevision,3,null,null,null,null,0);
 check($settings::revision($saved)===$settings::revision($get(12)),'Sales response revision');
 check((int)$get(12)['pdf_sales_order_mail_default']===0,'Sales setting save');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$salesRevision,3,null,null,null,null,1),'Stale sales setting accepted');
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/432_offer_sales_order_mail_default.sql'));
 check((int)$get(12)['pdf_sales_order_mail_default']===0,'Migration erased explicit default');
 $settings->save(2,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,1);
 check((int)$settings->rows(2,1)[1]['pdf_sales_order_mail_default']===1,'Default missing in settings read');
 rejects(fn()=>$settings->save(3,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,0),'Blocked sysadmin');
 rejects(fn()=>$settings->save(2,1,14,'inherit',$settings::revision($get(14)),3,null,null,null,null,0),'Foreign template');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,2),'Invalid default');
 $before=$get(12);$annual=$get(11);$foreign=$get(14);
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/429_offer_pdf_contact_visibility.sql');
 $pdo->exec($migration);$after=$get(12);$pdo->exec($migration);
 check($after===$get(12),'Migration not idempotent');
 check($after['pdf_contact_blocks_mode']==='hide','Daily seed missing');
 check($get(11)===$annual && $get(14)===$foreign && $get(16)['pdf_contact_blocks_mode']===null,'Other template or owner changed');
 check($get(15)['pdf_contact_blocks_mode']==='show','Existing choice overwritten');
 check($visibility::forOffer($pdo,['template_id'=>12])==='hide','Runtime setting missing');
 check($visibility::forOffer($pdo,['template_id'=>11])==='show','Annual changed');
 check($visibility::fromStand(['content'=>['offer'=>['template_id'=>12]],'catalogs'=>['template'=>[12=>$get(12)]]])==='hide','Captured setting missing');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$settings::revision($before),3,null,null,null,'show'),'Pre-migration form accepted');
 $saved=$settings->save(1,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'show');
 check($settings::revision($saved)===$settings::revision($get(12)),'Response revision incomplete');
 $pdo->exec($migration);check($get(12)['pdf_contact_blocks_mode']==='show','Repetition resets explicit show');
 $oldRevision=$settings::revision($get(12));
 $settings->save(2,1,12,'inherit',$oldRevision,3,null,null,null,'hide');
 rejects(fn()=>$settings->save(2,1,12,'inherit',$oldRevision,3,null,null,null,'show'),'Stale visibility form accepted');
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),1);
 check($get(12)['pdf_contact_blocks_mode']==='hide','Old cover form resets contact output');
 check((int)$get(12)['pdf_company_section_enabled']===0,'Contact save erases company choice');
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),3,null,null,1);
 check($get(12)['pdf_contact_blocks_mode']==='hide','Old company form erases contact choice');
 $settings->save(2,1,12,'combined',$settings::revision($get(12)),3,null,null,null,'show');
 check((int)$get(12)['pdf_company_section_enabled']===1,'Contact form erases explicit company choice');
 $settings->save(1,1,14,'inherit',$settings::revision($get(14)),3,null,null,null,'hide');
 check($get(14)['pdf_contact_blocks_mode']==='hide','Sysadmin foreign owner without membership');
 foreach([3,4] as $actor){rejects(fn()=>$settings->rows($actor,1),'Unauthorized read');rejects(fn()=>$settings->save($actor,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'show'),'Unauthorized write');}
 rejects(fn()=>$settings->save(2,1,14,'inherit',$settings::revision($get(14)),3,null,null,null,'show'),'Foreign template write');
 rejects(fn()=>$settings->save(2,2,14,'inherit',$settings::revision($get(14)),3,null,null,null,'show'),'Foreign tenant write');
 rejects(fn()=>$settings->save(2,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'invalid'),'Invalid mode');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
 rejects(fn()=>$settings->save(1,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'show'),'Revoked sysadmin');
 $pdo->exec('DELETE FROM role_permissions');
 rejects(fn()=>$settings->save(2,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'show'),'Revoked permission');$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $audit=json_decode($pdo->query("SELECT new_data FROM audit_logs WHERE entity_id='12' ORDER BY created_at DESC LIMIT 1")->fetchColumn(),true);
 check(array_key_exists('contacts_before',$audit)&&array_key_exists('contacts_after',$audit),'Audit misses visibility');
 $unchanged=$get(12);$pdo->exec('DROP TABLE audit_logs');
 try{$settings->save(2,1,12,'inherit',$settings::revision($get(12)),contactDefaults:[]);throw new RuntimeException('Missing defaults audit accepted');}catch(PDOException){}
 check($get(12)===$unchanged,'Defaults audit rollback failed');
 try{$settings->save(2,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,null,0);throw new RuntimeException('Missing sales audit accepted');}catch(PDOException){}
 check($get(12)===$unchanged,'Sales audit rollback failed');
 try{$settings->save(2,1,12,'inherit',$settings::revision($get(12)),3,null,null,null,'show');throw new RuntimeException('Missing audit accepted');}catch(PDOException){}
 check($get(12)===$unchanged,'Audit rollback lost');
 $pdo->exec('ALTER TABLE offer_templates DROP COLUMN pdf_contact_blocks_mode');
 $pdo->exec($migration);check($get(12)['pdf_contact_blocks_mode']==='hide','First column installation failed');
 echo "PASS: contact visibility migration/repetition, owner scope, explicit show, stored/captured output, old/stale forms, live permissions and atomic audit.\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
