<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Database\MigrationRunner;
use App\Tenancy\TenantOfferRoleStandardPreview;
use App\Tenancy\TenantOfferRoleStandardInstaller;
use App\Tenancy\OfferActionPermissionResolver;
function checkPreview(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkPreview(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Runtime ownership');
checkPreview(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Instance marker');
class InterleavedPDO extends PDO { public $beforeBegin = null; public function beginTransaction(): bool { $callback=$this->beforeBegin; $this->beforeBegin=null; if($callback)$callback($this); return parent::beginTransaction(); } }
$pdo=new InterleavedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking isolated,@@event_scheduler events')->fetch();
checkPreview(str_starts_with($server['version'],'10.11.')&&realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Isolated MariaDB only');
$db='weconnect_offer_role_install_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'active'),(5,'active'),(6,'locked'),(7,'active')");
 $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)); CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)); CREATE TABLE role_permissions(role_id INT,permission_id INT)");
 foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $f)foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$f)) as $sql)$pdo->exec($sql);
 $scopeSql=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-scopes.sql');
 foreach(MigrationRunner::splitStatements($scopeSql) as $sql)if(preg_match('/CREATE TABLE (tenant_role_offer_scopes|tenant_offer_scope_audit)\s*\(/',$sql))$pdo->exec($sql);
 $pdo->exec("INSERT INTO roles VALUES(1,'admin','Administrator'),(2,'sales_internal','Innendienst'),(3,'sales_external','Kundenbetreuer'),(4,'viewer','Lesend'),(5,'disponent','Disponent'),(6,'sysadmin','Sysadmin'),(7,'offer_sales_potential','Potential')");
 $pdo->exec("INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(3,4),(4,4),(5,5),(6,6),(7,6)");
 $pdo->exec("INSERT INTO permissions VALUES(1,'offers.view'),(2,'offers.mail'),(3,'offers.sales_potential'); INSERT INTO role_permissions VALUES(1,1),(2,1),(3,1),(4,1),(5,1),(5,2),(7,3)");
 foreach(['admin','sales_internal','sales_external','viewer','disponent'] as $i=>$code){$id=$i+1;$pdo->prepare('INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(?,1,?,?)')->execute([$id,$code,$code]);$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES($id,1,'active'); INSERT INTO tenant_user_roles VALUES($id,1,$id)");}
 $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=1; INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(10,2,'admin','Other tenant'); INSERT INTO tenant_permission_scopes VALUES(1,'tenders',1),(2,'offers',1); INSERT INTO tenant_role_permissions VALUES(1,1,'tenders',3),(2,10,'offers',1)");

 foreach(['tenant-permission-administration.sql','tenant-action-administration.sql'] as $f)foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$f)) as $sql)$pdo->exec($sql);
 foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/_database/migrations/343_tenant_sysadmin_administration.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("CREATE TABLE audit_logs(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED,event_type VARCHAR(100) NOT NULL,entity_type VARCHAR(100),entity_id VARCHAR(100),message TEXT,new_data JSON,created_at DATETIME NOT NULL) ENGINE=InnoDB");
 $allTables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 $capture=static function()use($pdo,$allTables):array{$result=[];foreach($allTables as $t){$rows=$pdo->query('SELECT * FROM `'.$t.'`')->fetchAll();usort($rows,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$result[$t]=$rows;}return $result;};
 $preview=new TenantOfferRoleStandardPreview($pdo);$installer=new TenantOfferRoleStandardInstaller($pdo,'/private/tmp');
 $reject=static function(callable $f,string $class,string $label):void {try{$f();}catch(Throwable $e){checkPreview($e instanceof $class,$label.': unexpected '.get_class($e).' '.$e->getMessage());return;}throw new RuntimeException($label.': accepted');};
 $reject(fn()=>$preview->readInTransaction('all_read'),LogicException::class,'Snapshot without transaction');
 $plan=$installer->inspect('all_read');$hash=$plan['snapshot_sha256'];$baseline=$capture();
 foreach([1,2,3,4,5,6,0] as $actor)$reject(fn()=>$installer->apply($actor,'all_read',$hash),DomainException::class,'Non-global or locked actor');
 $reject(fn()=>$installer->apply(7,'all_read',str_repeat('a',64)),App\Tenancy\PermissionConflict::class,'Stale preview');
 $reject(fn()=>$installer->apply(7,'own',$hash),App\Tenancy\PermissionConflict::class,'Changed requested standard');
 checkPreview($capture()===$baseline,'Rejected commands changed records');
 foreach(['tenant_permission_audit','tenant_offer_scope_audit','tenant_action_permission_audit','audit_logs'] as $table){
  $pdo->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON ".$table." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='injected audit failure'");
  $reject(fn()=>$installer->apply(7,'all_read',$hash),PDOException::class,'Audit rollback '.$table);
  checkPreview($capture()===$baseline&&!$pdo->inTransaction(),'Partial records after failed audit '.$table);
  $pdo->exec('DROP TRIGGER fail_audit');
 }
 $reject(fn()=>(new TenantOfferRoleStandardInstaller($pdo,dirname(__DIR__)))->apply(7,'all_read',$hash),DomainException::class,'Public evidence path');
 checkPreview($capture()===$baseline,'Invalid evidence path changed database');
 // The initial read-only inspection starts a transaction too: trigger only after its snapshot.
 $pdo->beforeBegin=static function(InterleavedPDO $p):void{$p->beforeBegin=static function(PDO $p):void{$p->exec('DELETE FROM user_roles WHERE user_id=7');};};
 $reject(fn()=>$installer->apply(7,'all_read',$hash),DomainException::class,'Role revoked after preview');
 $pdo->exec('INSERT INTO user_roles VALUES(7,6)');checkPreview($capture()===$baseline,'Role revocation left defaults');
 $pdo->beforeBegin=static function(InterleavedPDO $p):void{$p->beforeBegin=static function(PDO $p):void{$p->exec("INSERT INTO tenant_permission_scopes VALUES(1,'offers',1)");};};
 $reject(fn()=>$installer->apply(7,'all_read',$hash),App\Tenancy\PermissionConflict::class,'Scope enabled after preview');
 $pdo->exec("DELETE FROM tenant_permission_scopes WHERE tenant_id=1 AND scope_code='offers'");
 checkPreview($capture()===$baseline,'Activation race left defaults');
 $oldWait=(int)$pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn();
 $result=$installer->apply(7,'all_read',$hash);
 checkPreview($result['mode']==='prepared_inactive'&&$result['inserted']===['scopes'=>1,'policies'=>1,'data_levels'=>5,'action_values'=>195,'object_scopes'=>5],'Unexpected insertion counts');
 checkPreview((int)$pdo->query('SELECT @@SESSION.innodb_lock_wait_timeout')->fetchColumn()===$oldWait,'Session timeout leaked');
 $after=$capture();$expectedChanged=['tenant_permission_scopes','tenant_action_policies','tenant_role_permissions','tenant_role_action_permissions','tenant_role_offer_scopes','tenant_permission_audit','tenant_action_permission_audit','tenant_offer_scope_audit','audit_logs'];
 foreach($baseline as $table=>$rows)if(!in_array($table,$expectedChanged,true))checkPreview($after[$table]===$rows,'Unexpected table change '.$table);
 foreach($expectedChanged as $table)foreach($baseline[$table] as $row)checkPreview(in_array($row,$after[$table],true),'Existing row lost '.$table);
 foreach(['tenant_permission_audit','tenant_action_permission_audit','tenant_offer_scope_audit'] as $table){checkPreview(count($after[$table])===5,'Missing role audits');foreach($after[$table] as $a)checkPreview((int)$a['actor_id']===7,'Wrong audit actor');}
 checkPreview(count($after['audit_logs'])===1,'Missing overall audit');
 foreach($after['tenant_action_permission_audit'] as $audit){$old=json_decode($audit['before_decisions'],true);$new=json_decode($audit['after_decisions'],true);checkPreview(count($old)===39&&array_unique(array_values($old))===['inherit']&&count($new)===39,'Audit action map');}
 $evidence=$result['evidence_directory'];checkPreview((fileperms($evidence)&0777)===0700,'Evidence directory permissions');
 foreach(file($evidence.'/manifest.sha256',FILE_IGNORE_NEW_LINES) as $line){[$sha,$file]=explode('  ',$line,2);checkPreview(hash_equals($sha,hash_file('sha256',$evidence.'/'.$file)),'Evidence checksum');checkPreview((fileperms($evidence.'/'.$file)&0777)===0600,'Private evidence permissions');}
 $resolver=new OfferActionPermissionResolver($pdo);foreach([1,2,3,4,5,6,7] as $actor)foreach(App\Tenancy\OfferActionCatalog::LABELS as $key=>$label)checkPreview(!$resolver->resolve($actor,1,'action.offers.'.$key)->permissionGranted,'Inactive permissions leaked');
 $repeat=$installer->apply(7,'all_read',$result['after']['snapshot_sha256']);checkPreview($repeat['mode']==='already_prepared'&&$capture()===$after,'Repeat changed database/audit');
 $reject(fn()=>$installer->apply(7,'all_read',$hash),App\Tenancy\PermissionConflict::class,'Original hash replay');
 $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=1 AND role_id=1 AND action_code='action.offers.edit'");
 $conflicted=$capture();$r=$installer->inspect('all_read');$reject(fn()=>$installer->apply(7,'all_read',$r['snapshot_sha256']),DomainException::class,'Custom rights overwritten');checkPreview($capture()===$conflicted,'Conflict not preserved');
 $pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=1 AND role_id=1 AND action_code='action.offers.edit'; DELETE FROM tenant_role_action_permissions WHERE tenant_id=1 AND role_id=3 AND action_code='action.offers.view'; INSERT INTO tenant_user_action_overrides VALUES(3,1,'offers','action.offers.edit',0)");
 $partial=$installer->inspect('all_read');$r=$installer->apply(7,'all_read',$partial['snapshot_sha256']);checkPreview($r['inserted']['action_values']===1&&array_sum($r['inserted'])===1,'Partial set not completed minimally');checkPreview($r['after']['personal_overrides']['action_rows']===1,'Personal override lost');
 $pdo->exec("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=1 AND scope_code='offers'");$active=$installer->inspect('all_read');$reject(fn()=>$installer->apply(7,'all_read',$active['snapshot_sha256']),DomainException::class,'Enabled policy accepted');
 echo "PASS: 195 inactive defaults, exact audit and evidence, repeat protection, partial completion, unchanged legacy/other tenants, denied normal/locked/revoked actor, activation race, stale snapshot, conflicts, personal overrides and four audit failure rollbacks.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
