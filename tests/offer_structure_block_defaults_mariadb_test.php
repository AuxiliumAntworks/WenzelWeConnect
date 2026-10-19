<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\{OfferStructureBlockSettings,OfferStructureService,OfferStructureLayout,OfferBlockInstanceService};
use App\Core\{Database,DatabaseSchema};
use App\Database\MigrationRunner;
$runtime=getenv('STRUCTURE_TEST_RUNTIME') ?: '/private/tmp/weconnect-structure-blocks-20261019/mariadb';
if (!str_starts_with($runtime,'/private/tmp/') || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') { throw new RuntimeException('Synthetic test runtime required'); }
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_getuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db='structure_defaults_test_'.getmypid();$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$pdo);
function same(mixed $a,mixed $b,string $why):void{if($a!==$b)throw new RuntimeException($why.': '.json_encode([$a,$b]));}
function denied(callable $f,string $why):void{try{$f();}catch(DomainException){return;}throw new RuntimeException('Expected rejection: '.$why);}
try {
foreach([
'CREATE TABLE offers(id INT PRIMARY KEY,tenant_id INT)',
'CREATE TABLE app_tenants(id INT PRIMARY KEY)',
'INSERT INTO offers VALUES(21,1),(22,2)',
'INSERT INTO app_tenants VALUES(1),(2)',
'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40))',
'CREATE TABLE user_roles(user_id INT,role_id INT)',
'CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(80))',
'CREATE TABLE role_permissions(role_id INT,permission_id INT)',
'CREATE TABLE offer_blocks(id INT PRIMARY KEY,code VARCHAR(80),name VARCHAR(180),block_type VARCHAR(30),group_code VARCHAR(50),default_title VARCHAR(180),default_content TEXT,default_data_json LONGTEXT,config_json LONGTEXT,structure_area_key VARCHAR(80),is_active INT DEFAULT 1,deleted_at DATETIME NULL,updated_at DATETIME NULL,updated_by INT NULL)',
'CREATE TABLE offer_block_instances(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,block_id INT,block_code VARCHAR(80),title VARCHAR(180),content TEXT,data_json LONGTEXT,page_hint VARCHAR(80),sort_order INT,is_enabled INT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME,structure_area VARCHAR(80))',
'CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(30),entity_id VARCHAR(30),ip_address VARCHAR(80),user_agent VARCHAR(255),message TEXT,new_data LONGTEXT,created_at DATETIME)',
"INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'blocked')",
"INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'reader','Reader')",
'INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(4,1)',
"INSERT INTO permissions VALUES(1,'settings.edit'),(2,'offers.blocks')",
'INSERT INTO role_permissions VALUES(2,1),(2,2)',
"INSERT INTO offer_blocks(id,code,name,block_type,group_code,default_title,default_content,default_data_json,config_json,structure_area_key) VALUES(10,'test.text','Testbaustein','text','general','Test','Unverändert','{}','{}','general')",
"INSERT INTO offer_block_instances(offer_id,block_id,block_code,title,content,data_json,sort_order,is_enabled,structure_area) VALUES(21,10,'test.text','Alt','Historischer Text','{}',30,1,'general'),(22,10,'test.text','Alt fremder Mandant','Historischer Text 2','{}',50,1,'general')",
] as $sql)$pdo->exec($sql);
OfferStructureService::rulesSchemaEnsure($pdo);
$snapshot = new App\Tenancy\TenantOfferContentSnapshot($pdo);
$fingerprintBefore = $snapshot->fingerprint(1,21);
$catalogBefore = (function()use($pdo,$snapshot){$pdo->beginTransaction();try{return (new App\Tenancy\TenantOfferPdfCatalogs($pdo))->capture(1,$snapshot->capture(1,21));}finally{$pdo->rollBack();}})();
$libraryBefore=$pdo->query('SELECT * FROM offer_blocks')->fetchAll();
$beforeMigration=$pdo->query('SELECT * FROM offer_block_instances')->fetchAll();
$service=new OfferStructureBlockSettings($pdo);
same(false,$service->ready(),'Missing migration is detected');
for($i=0;$i<2;$i++)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/457_offer_structure_block_insert_defaults.sql'))as$sql)$pdo->exec($sql);
DatabaseSchema::cachedColumns($pdo,'offer_blocks',true);DatabaseSchema::cachedColumns($pdo,'offer_block_instances',true);
same(true,$service->ready(),'Migration repeatable');
$before=$pdo->query('SELECT * FROM offer_block_instances')->fetchAll();
foreach($before as $i=>$row){unset($row['structure_fixed_area_key']);same($beforeMigration[$i],$row,'Migration preserves historical values');}
$block=fn()=>$pdo->query('SELECT * FROM offer_blocks WHERE id=10')->fetch();
$revision=fn()=>($service->rows($pdo->query('SELECT * FROM offer_structure_rules')->fetchAll()))[0]['insert_revision'];
$rules=OfferStructureService::rules(true);$layout=new OfferStructureLayout($rules);
same($beforeMigration,array_map([App\Services\OfferServiceGroupPolicy::class,'snapshotRow'],$before),'Historical fingerprints ignore nullable additive metadata');
$oldResolved=array_map(fn($b)=>$layout->area($b+['library_structure_area_key'=>'general']),$before);
$service->assign(1,null,10,'terms',$revision());
same($before,$pdo->query('SELECT * FROM offer_block_instances')->fetchAll(),'Assignment must not mutate any existing offer');
same($oldResolved,array_map(fn($b)=>$layout->area($b+['library_structure_area_key'=>'general']),$before),'Existing read result unchanged');
same('general',$block()['structure_area_key'],'Legacy mapping untouched');
same($fingerprintBefore,$snapshot->fingerprint(1,21),'Real content fingerprint unchanged after migration/assignment');
$pdo->beginTransaction();try{same($catalogBefore,(new App\Tenancy\TenantOfferPdfCatalogs($pdo))->capture(1,$snapshot->capture(1,21)),'PDF catalog inputs unchanged');}finally{$pdo->rollBack();}
$stale=$revision();$service->assign(2,null,10,'rail',$stale);
denied(fn()=>$service->assign(1,null,10,'terms',$stale),'stale form');
OfferBlockInstanceService::create($pdo,$block(),21,60,1,null,'general');
$new=$pdo->query('SELECT * FROM offer_block_instances ORDER BY id DESC LIMIT 1')->fetch();
same('rail',$new['structure_area'],'Insertion chooses current default');
same('rail',$new['structure_fixed_area_key'],'Insertion snapshots default');
same('rail',$layout->area($new+['library_structure_area_key'=>'general']),'Stored snapshot overrides legacy library area');
$service->assign(1,null,10,'terms',$revision());
same('rail',$layout->area($new+['library_structure_area_key'=>'terms']),'Later default cannot move earlier insertions');
same($new,$pdo->query('SELECT * FROM offer_block_instances ORDER BY id DESC LIMIT 1')->fetch(),'Later save leaves inserted row unchanged');
OfferBlockInstanceService::create($pdo,$block(),22,70,2);
$second=$pdo->query('SELECT * FROM offer_block_instances ORDER BY id DESC LIMIT 1')->fetch();same('terms',$second['structure_fixed_area_key'],'Next insert uses changed default');
$service->assign(1,null,10,'',$revision());
same(null,OfferStructureBlockSettings::insertionArea($pdo,10),'Remove future default');
same('terms',$layout->area($second),'Removing default preserves snapshots');
$service->assign(1,null,10,'terms',$revision());
foreach([3,4] as $actor)denied(fn()=>$service->assign($actor,null,10,'rail',$revision()),'ordinary/blocked actor');
denied(fn()=>$service->assign(1,3,10,'rail',$revision()),'role view cannot use sysadmin bypass');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$service->assign(1,null,10,'rail',$revision()),'revoked sysadmin role');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$pdo->exec('DELETE FROM role_permissions WHERE role_id=2 AND permission_id=2');denied(fn()=>$service->assign(2,null,10,'rail',$revision()),'settings edit alone cannot write block defaults');
denied(fn()=>$service->assign(1,null,10,'unknown',$revision()),'unknown area');
$pdo->exec("UPDATE offer_structure_rules SET is_active=0 WHERE area_key='rail'");denied(fn()=>$service->assign(1,null,10,'rail',$revision()),'inactive area');
$deletedRevision=$revision();$pdo->exec("UPDATE offer_blocks SET deleted_at=NOW() WHERE id=10");denied(fn()=>$service->assign(1,null,10,'terms',$deletedRevision),'deleted block');$pdo->exec('UPDATE offer_blocks SET deleted_at=NULL WHERE id=10');
$pdo->exec("CREATE TRIGGER reject_structure_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
$prior=$pdo->query('SELECT * FROM offer_structure_block_defaults')->fetchAll();try{$service->assign(1,null,10,'general',$revision());throw new RuntimeException('Missing audit failure');}catch(PDOException){}
same($prior,$pdo->query('SELECT * FROM offer_structure_block_defaults')->fetchAll(),'Audit failure rolls back assignment');$pdo->exec('DROP TRIGGER reject_structure_audit');
$rows=$service->rows($pdo->query('SELECT * FROM offer_structure_rules')->fetchAll());same('terms',$rows[0]['insert_area'],'Reload displays persisted mapping');
same($before,$pdo->query('SELECT * FROM offer_block_instances WHERE id<=2')->fetchAll(),'Historical rows from both offers remain byte-equivalent');
same('future_insertions',json_decode($pdo->query('SELECT new_data FROM audit_logs ORDER BY id LIMIT 1')->fetchColumn(),true)['scope'],'Audited scope');
$pdo->exec("UPDATE offer_structure_rules SET is_active=0 WHERE area_key='terms'");denied(fn()=>OfferBlockInstanceService::create($pdo,$block(),22,80,2),'disabled configured area cannot silently insert elsewhere');
same('terms',$layout->area($second),'Existing snapshot unaffected by target becoming inactive');
same($libraryBefore,$pdo->query('SELECT * FROM offer_blocks')->fetchAll(),'All historical catalog values and timestamps unchanged');
echo "PASS: repeated additive migration; existing offers preserved; insert/reload/freeze/reset; live authority, role view/revocation; conflict/deleted/inactive input; atomic audit rollback.\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
