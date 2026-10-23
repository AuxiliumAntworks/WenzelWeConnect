<?php
declare(strict_types=1);
namespace App\Services {
 final class CustomerActivityNotificationService {
  public static array $calls=[];
  public static function notify(\PDO $pdo,string $event,int $id,?int $actor=null):array {
   if(!$pdo->inTransaction())self::$calls[]=$id; return [];
  }
 }
}
namespace {
require dirname(__DIR__).'/vendor/autoload.php';
use App\Core\Database;
use App\Database\MigrationRunner;
use App\Services\OfferFormSaveService;
use App\Services\OfferCreationTemplateCatalog;
function check(bool $ok,string $message):void {if(!$ok)throw new \RuntimeException($message);}
function rejects(callable $fn,string $contains=''):void {try{$fn();}catch(\Throwable $e){check($contains===''||str_contains($e->getMessage(),$contains),$e->getMessage());return;}throw new \RuntimeException('Expected rejection: '.$contains);}
function current_user_is_superadmin():bool{return false;}
class PresetPdo extends \PDO {public function lastInsertIdForTable(string $table):string|false{return parent::lastInsertId();}}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic runtime required');
$pdo=new PresetPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
check(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Synthetic server required');
$db='weconnect_preset_writer_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
 $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
 $_ENV['TENANT_OFFER_READS']='0';$_ENV['OFFER_SERVICE_GROUPS']='1';$_ENV['OFFER_CREATION_TEMPLATES']='1';
 $schema=[
 'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
 'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
 'CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
 'CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(40))',
 'CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(100))',
 'CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT)',
 'CREATE TABLE offers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,tenant_id INT UNSIGNED,offer_number VARCHAR(80) UNIQUE,title VARCHAR(200),customer_id INT,customer_contact_id INT,template_id INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,status VARCHAR(40),hidden_at DATETIME NULL,version_root_id INT,version_number INT,source_offer_id INT)',
 'CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label VARCHAR(200),description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE offer_blocks(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100),default_title VARCHAR(100),default_content TEXT,default_data_json TEXT,config_json TEXT,group_code VARCHAR(100),is_active INT,block_type VARCHAR(40),sort_order INT DEFAULT 100)',
 'CREATE TABLE offer_block_template_sets(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190),code VARCHAR(190) UNIQUE,description TEXT,sort_order INT,is_active INT,created_at DATETIME,updated_at DATETIME)',
 'CREATE TABLE offer_block_template_items(id INT AUTO_INCREMENT PRIMARY KEY,template_id INT,block_id INT,sort_order INT)',
 'CREATE TABLE offer_block_instances(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(100),title VARCHAR(190),content LONGTEXT,data_json LONGTEXT,page_hint VARCHAR(100),sort_order INT,document_sort_order INT,group_code VARCHAR(100),structure_area VARCHAR(100),structure_parent_id INT NULL,display_number VARCHAR(30),is_enabled INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,edit_status VARCHAR(40))',
 'CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(45),user_agent TEXT,old_data JSON,new_data JSON,message TEXT,created_at DATETIME)',
 ];foreach($schema as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 foreach(['offer_block_categories','offer_sections','offer_items','offer_documents','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table)$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY)');
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'inactive'),(4,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(3,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1); INSERT INTO app_tenants VALUES(1,'wenzel'); INSERT INTO customers VALUES(1,'Synthetic'); INSERT INTO customer_contacts VALUES(1,1)");
 App\Services\OfferCompanyService::ensureSchema($pdo);App\Services\LoadSecuringService::ensureSchema($pdo);
 $pdo->exec("CREATE TABLE offer_templates(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(180),description TEXT,template_type VARCHAR(20),intro_text TEXT,footer_text TEXT,terms_text TEXT,is_default INT,is_active INT,created_at DATETIME,updated_at DATETIME); INSERT INTO offer_templates(id,name,template_type,is_default,is_active) VALUES(1,'Standardangebot','standard',1,1)");
 foreach(['398_offer_service_groups.sql','413_offer_creation_templates.sql','414_offer_pdf_templates.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);
 foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/435_offer_pdf_intro_content.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec('ALTER TABLE offers ADD COLUMN service_sections_version TINYINT UNSIGNED NULL');
 $libraries=[[1,'logistics.services','Logistik','logistics_container'],[2,'freight.table','Jahrestarif','freight'],[3,'freight.spot','Tagespreis','freight'],[4,'terms.conditions','Bedingungen','terms'],[5,'cover.customer','Deckblatt','front'],[6,'intro.signature','Einleitung','front']];
 $s=$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type) VALUES(?,?,?,?,?,?,?, ?,1,?)');
 foreach($libraries as [$bid,$code,$name,$area])$s->execute([$bid,$code,$name,$name,'Vorlage '.$name,'{}','{}',$area,'text']);
 $ids=array_column(OfferCreationTemplateCatalog::choices($pdo),'id','pdf_layout_key');$annual=(int)$ids['annual'];$daily=(int)$ids['daily'];
 $pdo->prepare('UPDATE offer_templates SET pdf_intro_content=? WHERE id=?')->execute(['Jahrestext & Prüfung',$annual]);
 $pdo->prepare('UPDATE offer_templates SET pdf_intro_content=? WHERE id=?')->execute(['Tagestext & Prüfung',$daily]);
 $form=new OfferFormSaveService();$post=['offer_company_id'=>1,'customer_id'=>1,'customer_contact_id'=>1,'title'=>'Synthetic PDF offer','status'=>'draft'];
 $all=fn()=>$pdo->query('SELECT * FROM offer_block_instances ORDER BY id')->fetchAll();$offers=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM offers')->fetchColumn();
 foreach([[],['template_id'=>0],['template_id'=>1],['template_id'=>999],['template_id'=>[]],['creation_template_id'=>$annual]] as $bad){rejects(fn()=>$form->saveWithCreationTemplate($pdo,0,[],$bad+$post,1));check($offers()===0,'Invalid PDF choice created offer');}
 $saved=$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$annual],1);$id=(int)$saved['id'];
 $offer=fn()=>$pdo->query('SELECT * FROM offers WHERE id='.$id)->fetch();
 check((int)$offer()['template_id']===$annual&&$offer()['creation_template_id']===null,'Must store actual PDF template only');
 check($offer()['service_sections_version']===null,'Partial migration activated new annual layout');
 $initial=$all();check(count($initial)===2,'PDF choice must not add service groups or preset blocks');
 check((string)$pdo->query("SELECT content FROM offer_block_instances WHERE offer_id=$id AND block_code='intro.signature'")->fetchColumn()==='Jahrestext & Prüfung','Annual template introduction not copied');
 check(App\Services\CustomerActivityNotificationService::$calls===[$id],'Notify once after commit');
 $pdo->exec("UPDATE offer_block_instances SET content='Individuell 47,91',data_json='{\"price\":47.91}',edit_status='complete' WHERE offer_id=$id");$before=$all();
 $form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$daily,'pdf_template_previous'=>$annual],2);
 check($all()===$before,'PDF switch changes block rows');check((int)$offer()['template_id']===$daily,'PDF switch not persisted');
 check($offer()['service_sections_version']===null,'Template switch upgraded existing offer');
 $pdo->prepare('UPDATE offer_templates SET is_active=0 WHERE id=?')->execute([$daily]);
 $form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$daily],2);check($all()===$before,'Unchanged save alters blocks');
 $form->saveWithCreationTemplate($pdo,$id,$offer(),$post,2);check((int)$offer()['template_id']===$daily,'Missing edit field clears PDF choice');
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$daily],1),'auswählen');
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual,'pdf_template_previous'=>$annual],1),'inzwischen');
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual,'pdf_template_previous'=>[]],1),'inzwischen');
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>0],1),'auswählen');
 foreach([3,4] as $actor)rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual],$actor));
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual],1));$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec("CREATE TRIGGER preset_audit_failure BEFORE INSERT ON offer_pdf_template_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit failure'");
 $count=$offers();$next=$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next'")->fetchColumn();
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$annual],1),'audit failure');check($offers()===$count&&$all()===$before,'Failure leaves offer or blocks');
 check($pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next'")->fetchColumn()===$next,'Failure consumes number');
 rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual],1),'audit failure');check((int)$offer()['template_id']===$daily,'Audit failure changes PDF assignment');$pdo->exec('DROP TRIGGER preset_audit_failure');
 check(App\Services\CustomerActivityNotificationService::$calls===[$id],'Failure triggers notification');
 $pdo->beginTransaction();$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$annual],1);check($pdo->inTransaction(),'Unexpected commit');$pdo->rollBack();check($offers()===$count,'Outer rollback failed');
 $pdo->exec('UPDATE offers SET template_id=1 WHERE id='.$id);$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>1],1);check($all()===$before,'Historical edit changes blocks');
 $form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$annual],1);check($all()===$before,'Historical PDF switch applies defaults');
 $pdo->exec("UPDATE offers SET status='archived' WHERE id=$id");rejects(fn()=>$form->saveWithCreationTemplate($pdo,$id,$offer(),$post+['template_id'=>$daily],1),'gesperrt');
 $pdo->prepare('UPDATE offer_templates SET is_active=1 WHERE id=?')->execute([$daily]);
 $dailyId=(int)$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$daily],1)['id'];
 check((string)$pdo->query("SELECT content FROM offer_block_instances WHERE offer_id=$dailyId AND block_code='intro.signature'")->fetchColumn()==='Tagestext & Prüfung','Daily template introduction not copied');
 check($pdo->query('SELECT service_sections_version FROM offers WHERE id='.$dailyId)->fetchColumn()===null,'Daily offer upgraded');
 $pdo->exec('UPDATE offers SET service_sections_version=NULL WHERE id='.$dailyId);
 $old=$pdo->query('SELECT * FROM offers WHERE id='.$dailyId)->fetch();
 $form->saveWithCreationTemplate($pdo,$dailyId,$old,$post+['template_id'=>$annual,'service_sections_version'=>1],1);
 check($pdo->query('SELECT service_sections_version FROM offers WHERE id='.$dailyId)->fetchColumn()===null,'Existing offer upgraded by save/template switch/forged marker');
 check(OfferCreationTemplateCatalog::snapshotOffer(['id'=>9,'service_sections_version'=>null])===['id'=>9],'Historical fingerprint changed');
 // Exercise migration twice against populated synthetic offers, then real instance creation.
 $pdo->exec("ALTER TABLE offer_blocks MODIFY id INT UNSIGNED AUTO_INCREMENT, ADD category_id INT, ADD description TEXT, ADD sector_code VARCHAR(40), ADD default_display_number VARCHAR(40), ADD is_required INT DEFAULT 0, ADD is_repeatable INT DEFAULT 1, ADD structure_area_key VARCHAR(80), ADD created_at DATETIME, ADD updated_at DATETIME");
 $pdo->exec("ALTER TABLE offer_block_categories ADD code VARCHAR(80); INSERT INTO offer_block_categories VALUES(1,'additional'),(2,'surcharges')");
 foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/114_offer_structure_rules.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("UPDATE offer_structure_rules SET sort_order=250 WHERE area_key='road_additional'; INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,category_id) VALUES(7,'surcharge.transit_time','Laufzeiten','Laufzeiten','im Punkt <b>Zusatzleistungen</b>','{}','{\"editor\":\"service_options\"}','timetable',1,'surcharge',1),(10,'surcharge.additional_services','Zusatzleistungen','Zusatzleistungen','','{}','{\"editor\":\"service_options\"}','services_additional',1,'surcharge',1)");
 $pdo->exec("CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id)); CREATE TABLE tenant_offer_resource_grants(resource_kind VARCHAR(40),resource_id INT,tenant_id INT,created_by INT,created_at DATETIME,PRIMARY KEY(resource_kind,resource_id,tenant_id)); INSERT INTO tenant_offer_resources VALUES('block',10,1); INSERT INTO tenant_offer_resources SELECT 'structure_rule',id,1 FROM offer_structure_rules WHERE area_key='road_additional'; INSERT INTO tenant_offer_resource_grants VALUES('block',10,5,1,NOW())");
 $pdo->exec('ALTER TABLE offers DROP COLUMN service_sections_version');
 App\Services\OfferStructureService::rules(true);
 $priorRules=$pdo->query('SELECT * FROM offer_structure_rules ORDER BY id')->fetchAll();
 $priorAdditionalOrder=(int)$pdo->query("SELECT sort_order FROM offer_structure_rules WHERE area_key='road_additional'")->fetchColumn();
 $priorOffers=$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll();$priorInstances=$all();
 $migration=MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/463_offer_service_sections.sql'));
 $start=microtime(true);foreach($migration as $sql)$pdo->exec($sql);$firstMs=(microtime(true)-$start)*1000;
 $catalogBeforeRepeat=$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
 foreach($migration as $sql)$pdo->exec($sql);
 check(array_map([OfferCreationTemplateCatalog::class,'snapshotOffer'],$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll())===array_map([OfferCreationTemplateCatalog::class,'snapshotOffer'],$priorOffers)&&$all()===$priorInstances,'Migration rewrote existing offers or instances');
 check($pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll()===$catalogBeforeRepeat,'Migration not repeatable');
 $newBlock=$pdo->query("SELECT * FROM offer_blocks WHERE code='surcharge.catalog'")->fetch();
 check((int)$newBlock['category_id']===2&&$newBlock['structure_area_key']==='road_surcharge','Wrong library category/area');
 check((int)$pdo->query("SELECT sort_order FROM offer_structure_rules WHERE area_key='road_surcharge'")->fetchColumn()===$priorAdditionalOrder+1,'New rule ignores current additional position');
 check((int)$pdo->query("SELECT owner_tenant_id FROM tenant_offer_resources WHERE resource_kind='block' AND resource_id=".$newBlock['id'])->fetchColumn()===1,'Resource ownership not inherited');
 check((int)$pdo->query("SELECT tenant_id FROM tenant_offer_resource_grants WHERE resource_kind='block' AND resource_id=".$newBlock['id'])->fetchColumn()===5,'Existing grant not preserved');
 App\Services\OfferStructureService::rules(true);
 check($pdo->query("SELECT * FROM offer_structure_rules WHERE area_key<>'road_surcharge' ORDER BY id")->fetchAll()===$priorRules,'New category shifts old structure numbers');
 $fresh=(int)$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$annual],1)['id'];
 check((int)$pdo->query('SELECT service_sections_version FROM offers WHERE id='.$fresh)->fetchColumn()===1,'Fully migrated new annual marker missing');
 $newDaily=(int)$form->saveWithCreationTemplate($pdo,0,[],$post+['template_id'=>$daily],1)['id'];
 check($pdo->query('SELECT service_sections_version FROM offers WHERE id='.$newDaily)->fetchColumn()===null,'Fully migrated new daily upgraded');
 foreach([7,10,(int)$newBlock['id']] as $bid){
  $library=$pdo->query('SELECT * FROM offer_blocks WHERE id='.$bid)->fetch();
  App\Services\OfferBlockInstanceService::create($pdo,$library,$fresh,100,1);
  $created=$pdo->query('SELECT * FROM offer_block_instances WHERE id='.$pdo->lastInsertId())->fetch();
  check(json_decode($created['data_json'],true)['service_sections_version']===1,'New instance marker missing');
  App\Services\OfferBlockTemplateService::reloadInstanceFromCurrentLibrary($pdo,$fresh,(int)$created['id'],$created+['library_code'=>$library['code'],'library_default_data_json'=>$library['default_data_json'],'library_default_content'=>$library['default_content'],'library_default_title'=>$library['default_title']],[],1);
  $reloaded=$pdo->query('SELECT * FROM offer_block_instances WHERE id='.(int)$created['id'])->fetch();
  check(json_decode($reloaded['data_json'],true)['service_sections_version']===1,'Library reload dropped marker');
  if($bid===7)check($reloaded['content']==='in diesem Baustein unter Weitere Laufzeiten','Reload points to old block');
  if($bid===7)check($created['content']==='in diesem Baustein unter Weitere Laufzeiten','New introduction points to old block');
 }
 $legacyLibrary=$pdo->query('SELECT * FROM offer_blocks WHERE id=7')->fetch();
 App\Services\OfferBlockInstanceService::create($pdo,$legacyLibrary,$dailyId,100,1);
 $legacyInstance=$pdo->query('SELECT * FROM offer_block_instances WHERE id='.$pdo->lastInsertId())->fetch();
 check(!isset(json_decode($legacyInstance['data_json'],true)['service_sections_version'])&&$legacyInstance['content']==='im Punkt <b>Zusatzleistungen</b>','Existing offer upgraded when loading block');
 foreach([$dailyId,$newDaily] as $existingId){
 $priorOffer=$pdo->query('SELECT * FROM offers WHERE id='.$existingId)->fetch();
 $priorInstances=$pdo->query('SELECT * FROM offer_block_instances WHERE offer_id='.$existingId.' ORDER BY id')->fetchAll();
 App\Services\OfferBlockInstanceService::create($pdo,$newBlock,$existingId,110,1);
 $added=$pdo->query('SELECT * FROM offer_block_instances WHERE id='.$pdo->lastInsertId())->fetch();
 check($added['block_code']==='surcharge.catalog','Existing offer cannot add surcharge');
 check(App\Services\OfferServiceSections::fixedType($added)==='surcharge','Existing-offer surcharge has wrong category');
 check(!App\Services\OfferServiceSections::ownsOptionalTransit($added),'Existing-offer surcharge contains optional transit');
 check(!isset(json_decode($added['data_json'],true)['service_sections_version']),'Manual insertion upgrades old offer');
 check($pdo->query('SELECT * FROM offers WHERE id='.$existingId)->fetch()===$priorOffer,'Insertion changed existing offer');
 check($pdo->query('SELECT * FROM offer_block_instances WHERE offer_id='.$existingId.' AND id<>'.(int)$added['id'].' ORDER BY id')->fetchAll()===$priorInstances,'Insertion changed existing blocks/prices');
 }
 echo 'Migration: repeatable; existing offer/instance rows unchanged; preserved tenant grants; new/legacy instances and manual insertion in existing offers without changing stored blocks/prices passed. Local DDL+seed '.round($firstMs,2).' ms.'.PHP_EOL;
 echo "PASS: PDF template_id required/create/switch; no block preset or service groups; byte-identical existing blocks; old forms/history/inactive; Sysadmin/editor/locked/revoked; atomic audit+number rollback; no external delivery.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
}
