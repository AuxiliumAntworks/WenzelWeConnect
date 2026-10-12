<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferServiceGroupService as Groups;
use App\Services\OfferServiceGroupPolicy as Policy;
use App\Services\OfferServiceGroupLayout as Layout;
use App\Services\OfferStructureLayout;
use App\Services\OfferStructureService;
use App\Core\Database;
use App\Database\MigrationRunner;
function sgAssert(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
function sgReject(callable $action,string $message): void {try{$action();}catch(DomainException){return;}throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
sgAssert(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolierte Datenbank erforderlich.');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
sgAssert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Keine Produktivdatenbank.');
$db='weconnect_block_reset_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$_ENV['APP_ENV']='local';$_ENV['OFFER_SERVICE_GROUPS']='1';$_ENV['TENANT_OFFER_READS']='0';
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
try{
 $pdo->exec('USE `'.$db.'`');
 $schema=[
 'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
 'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
 'CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
 'CREATE TABLE offer_companies(id INT PRIMARY KEY,service_scope VARCHAR(40))',
 'CREATE TABLE offers(id INT PRIMARY KEY,offer_company_id INT,status VARCHAR(40),hidden_at DATETIME NULL,customer_id INT NULL)',
 'CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(100),name VARCHAR(100),default_title VARCHAR(100),default_content TEXT,default_data_json TEXT,config_json TEXT,group_code VARCHAR(100),is_active INT,block_type VARCHAR(40))',
 'CREATE TABLE offer_block_template_sets(id INT PRIMARY KEY,name VARCHAR(100),is_active INT)',
 'CREATE TABLE offer_block_instances(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(100),title VARCHAR(190),content LONGTEXT,data_json LONGTEXT,page_hint VARCHAR(100),sort_order INT,document_sort_order INT,group_code VARCHAR(100),structure_area VARCHAR(100),structure_parent_id INT NULL,display_number VARCHAR(30),is_enabled INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,edit_status VARCHAR(40))',
 ];foreach($schema as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 foreach([1,2] as $_)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/398_offer_service_groups.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'inactive'); INSERT INTO roles VALUES(1,'sysadmin','sysadmin'),(2,'editor','editor'); INSERT INTO user_roles VALUES(1,1),(2,2),(4,1); INSERT INTO permissions VALUES(1,'offers.edit'); INSERT INTO role_permissions VALUES(2,1); INSERT INTO offer_companies VALUES(1,'all'); INSERT INTO offers VALUES(10,1,'draft',NULL,NULL),(11,1,'draft',NULL,NULL),(12,1,'approved',NULL,NULL)");
 $libraries=[
 [1,'logistics.services','Logistik-Leistungen','logistics_container'],[2,'warehouse.logistics','Lagerlogistik','warehouse'],[3,'custom.text.lvs_versicherung','LVS','charges'],[4,'freight.table','Stückgut','freight'],[5,'surcharge.fuel','Treibstoff','charges'],[6,'terms.conditions','Offert- und Übernahmebedingungen','terms'],[7,'intro.signature','Einleitung','front'],[8,'cover.customer','Deckblatt','front'],[9,'custom.text.universal','Zusatzleistung','charges'],
 ];$s=$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type) VALUES(?,?,?,?,?,?,?,?,1,?)');
 foreach($libraries as [$id,$code,$name,$area])$s->execute([$id,$code,$name,$name,'Inhalt '.$name,'{}','{}',$area,'text']);
 $s=$pdo->prepare('INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,document_sort_order,group_code,structure_area,is_enabled,edit_status) VALUES(10,?,?,?,?,?,?,?,?,?,1,?)');
 foreach([7,8,3,5] as $id){[$bid,$code,$name,$area]=$libraries[$id-1];$s->execute([$bid,$code,'Individuell '.$name,'Gespeicherter Inhalt '.$name,json_encode(['customer_price'=>'47.91','custom'=>'Beibehalten']),$id*10,$id*10,$area,$area,'complete']);}
 $legacy=['id'=>12,'content'=>'Unverändert'];sgAssert(Policy::snapshotRow($legacy+['service_group_kind'=>null,'service_group_id'=>null,'service_group_order'=>0,'service_group_terms'=>0,'service_group_deleted_token'=>null])===$legacy,'Migration verändert historische Inhaltsfingerprints.');
 $pdo->exec('ALTER TABLE offer_blocks ADD sort_order INT DEFAULT 100');
 $pdo->exec('CREATE TABLE offer_block_categories(id INT PRIMARY KEY,name VARCHAR(100))');
 foreach(['offer_settings','offer_templates','offer_sections','offer_items','offer_documents','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table)$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY)');
 $pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(40),ip_address VARCHAR(60),user_agent TEXT,message TEXT,new_data LONGTEXT,created_at DATETIME)');
 $contactCodes=['wenzel.contact_group','wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'];
 foreach($contactCodes as $index=>$code){$pdo->prepare('INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,sort_order) VALUES(?,?,?,?,?,?,?,?,1,?,?)')->execute([20+$index,$code,$code,$code,'Frischer Standard','{}','{}','contact','text',200+$index*10]);}
 $pdo->exec("INSERT INTO offer_blocks(id,code,name,default_title,default_content,default_data_json,config_json,group_code,is_active,block_type,sort_order) VALUES(25,'custom.disabled','Inaktiv','Inaktiv','Nicht laden','{}','{}','general',0,'text',300)");
 $svc=new Groups($pdo);$reset=new \App\Services\OfferBlockResetService($pdo);
 $snapshot=static fn(int $offer):array=>$svc->rows($offer);
 $before=$snapshot(10);$other=$snapshot(11);$catalog=$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
 $_ENV['OFFER_SERVICE_GROUPS']='0';
 $result=$reset->reset(10,1);
 sgAssert($result['count']===4&&$result['defaults_loaded']===6,'Leeren lädt nicht genau sechs allgemeine Standards.');
 $after=$snapshot(10);$active=array_values(array_filter($after,fn($r)=>(int)$r['is_enabled']===1));
 $expected=['cover.customer','intro.signature',...$contactCodes];$codes=array_column($active,'block_code');sort($expected);sort($codes);sgAssert($codes===$expected,'Leistungsbausteine oder fehlende Standards.');
 foreach($before as $index=>$old){$actual=$after[$index];sgAssert((int)$actual['is_enabled']===0,'Altbaustein noch aktiv.');foreach(['is_enabled','updated_at','updated_by'] as $field){unset($old[$field],$actual[$field]);}sgAssert($actual===$old,'Alte Inhalte, Preise, Gruppenbezüge oder Bearbeitungsstatus geändert.');}
 sgAssert($snapshot(11)===$other&&$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll()===$catalog,'Fremdes Angebot oder Bibliothek geändert.');
 $group=array_values(array_filter($active,fn($r)=>$r['block_code']==='wenzel.contact_group'))[0];
 $childIds=json_decode($group['data_json'],true)['contact_child_ids'];sgAssert(count($childIds)===3&&!array_intersect($childIds,array_column($before,'id')),'Kontaktkinder verweisen auf alte Instanzen.');
 foreach($active as $row)if(in_array($row['id'],$childIds))sgAssert((int)$row['structure_parent_id']===(int)$group['id'],'Kontakt-Parent fehlt.');
 $audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();sgAssert((int)$audit['user_id']===1&&json_decode($audit['new_data'],true)===$result,'Akteur/Reset nicht protokolliert.');
 if($ui=getenv('BLOCK_RESET_UI_DIR')){if(!is_dir($ui))mkdir($ui,0700,true);file_put_contents($ui.'/cases.json',json_encode(['before'=>$before,'after'=>$active,'result'=>$result],JSON_THROW_ON_ERROR));}
 $_ENV['OFFER_SERVICE_GROUPS']='1';$again=$reset->reset(10,2);sgAssert($again['count']===6&&$again['defaults_loaded']===6,'Wiederholung/normaler Bearbeiter erzeugt aktive Duplikate.');
 $stable=$snapshot(10);$events=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
 foreach([3,4] as $actor){sgReject(fn()=>$reset->reset(10,$actor),'Unberechtigter oder gesperrter Benutzer schreibt.');sgAssert($snapshot(10)===$stable,'Abgewiesener Benutzer verändert Bausteine.');}
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');sgReject(fn()=>$reset->reset(10,1),'Rollenentzug ignoriert.');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 sgReject(fn()=>$reset->reset(12,1),'Gesperrtes Angebot geändert.');sgReject(fn()=>$reset->reset(999,1),'Fehlendes Angebot akzeptiert.');
 $_ENV['TENANT_OFFER_READS']='1';sgReject(fn()=>$reset->reset(10,1),'Mandanten-Betriebsfreigabe umgangen.');$_ENV['TENANT_OFFER_READS']='0';
 $pdo->exec("CREATE TRIGGER reset_insert_failure BEFORE INSERT ON offer_block_instances FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic block failure'");
 try{$reset->reset(10,1);throw new RuntimeException('Insertfehler ignoriert.');}catch(PDOException){}$pdo->exec('DROP TRIGGER reset_insert_failure');sgAssert($snapshot(10)===$stable,'Insertfehler hinterlässt leeres/halbes Angebot.');
 $pdo->exec("CREATE TRIGGER reset_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 try{$reset->reset(10,1);throw new RuntimeException('Auditfehler ignoriert.');}catch(PDOException){}$pdo->exec('DROP TRIGGER reset_audit_failure');sgAssert($snapshot(10)===$stable,'Auditfehler wird nicht zurückgerollt.');
 $pdo->exec("CREATE TRIGGER reset_role_revoked AFTER INSERT ON offer_block_instances FOR EACH ROW DELETE FROM user_roles WHERE user_id=1");
 sgReject(fn()=>$reset->reset(10,1),'Rollenentzug während Reset ignoriert.');$pdo->exec('DROP TRIGGER reset_role_revoked');sgAssert($snapshot(10)===$stable,'Rollenentzug hinterlässt Änderungen.');
 sgAssert((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===$events,'Fehlversuch protokolliert fälschlich Erfolg.');
 $pdo->exec('UPDATE offer_blocks SET is_active=0');sgReject(fn()=>$reset->reset(10,1),'Ohne Standards geleert.');sgAssert($snapshot(10)===$stable,'Fehlende Standards leeren Angebot.');$pdo->exec('UPDATE offer_blocks SET is_active=1 WHERE id<>25');
 $empty=$reset->reset(11,1);sgAssert($empty['count']===0&&$empty['defaults_loaded']===6,'Bereits leeres Angebot nicht neu initialisiert.');
 $pdo->beginTransaction();try{$reset->reset(10,1);throw new RuntimeException('Fremde Transaktion übernommen.');}catch(LogicException){}$pdo->rollBack();
 echo "PASS: Reset/Neuladen, Standards ohne Gruppenflag, sechs aktive Standards bei Wiederholung, alte Inhalte/Katalog/Fremdangebot erhalten, Kontaktbezüge, Sysadmin/Benutzer/Sperre/Rollenentzug, Insert-/Audit-Rollback.\n";
}finally{(new ReflectionProperty(Database::class,'pdo'))->setValue(null,null);$pdo->exec('DROP DATABASE `'.$db.'`');}
