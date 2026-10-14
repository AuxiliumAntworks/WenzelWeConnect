<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Database\MigrationRunner;
use App\Tenancy\TenantOfferRoleStandardPreview;
use App\Tenancy\OfferActionPermissionResolver;
function checkPreview(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
checkPreview(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Runtime ownership');
checkPreview(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Instance marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT VERSION() version,@@datadir datadir,@@skip_networking isolated,@@event_scheduler events')->fetch();
checkPreview(str_starts_with($server['version'],'10.11.')&&realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Isolated MariaDB only');
$db='weconnect_offer_role_preview_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'active'),(4,'active'),(5,'active'),(6,'locked'),(7,'active')");
 $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)); CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)); CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100)); CREATE TABLE role_permissions(role_id INT,permission_id INT)");
 foreach(['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $f)foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$f)) as $sql)$pdo->exec($sql);
 $scopeSql=file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-offer-scopes.sql');
 foreach(MigrationRunner::splitStatements($scopeSql) as $sql)if(preg_match('/CREATE TABLE tenant_role_offer_scopes\s*\(/',$sql))$pdo->exec($sql);
 $pdo->exec("INSERT INTO roles VALUES(1,'admin','Administrator'),(2,'sales_internal','Innendienst'),(3,'sales_external','Kundenbetreuer'),(4,'viewer','Lesend'),(5,'disponent','Disponent'),(6,'sysadmin','Sysadmin'),(7,'offer_sales_potential','Potential')");
 $pdo->exec("INSERT INTO user_roles VALUES(1,1),(2,2),(3,3),(3,4),(4,4),(5,5),(6,6),(7,6)");
 $pdo->exec("INSERT INTO permissions VALUES(1,'offers.view'),(2,'offers.mail'),(3,'offers.sales_potential'); INSERT INTO role_permissions VALUES(1,1),(2,1),(3,1),(4,1),(5,1),(5,2),(7,3)");
 foreach(['admin','sales_internal','sales_external','viewer','disponent'] as $i=>$code){$id=$i+1;$pdo->prepare('INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(?,1,?,?)')->execute([$id,$code,$code]);$pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES($id,1,'active'); INSERT INTO tenant_user_roles VALUES($id,1,$id)");}
 $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=1; INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(10,2,'admin','Other tenant'); INSERT INTO tenant_permission_scopes VALUES(1,'tenders',1),(2,'offers',1); INSERT INTO tenant_role_permissions VALUES(1,1,'tenders',3),(2,10,'offers',1)");
 $allTables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 $capture=static function()use($pdo,$allTables):array{$result=[];foreach($allTables as $t)$result[$t]=$pdo->query('SELECT * FROM `'.$t.'`')->fetchAll();return $result;};
 $before=$capture();$preview=new TenantOfferRoleStandardPreview($pdo);$r=$preview->run('all_read');
 checkPreview($capture()===$before&&!$pdo->inTransaction(),'Preview mutated data or kept transaction');
 checkPreview($r['inactive_preparation_possible']&&$r['missing']===['roles'=>0,'data_levels'=>5,'action_values'=>195,'object_scopes'=>5],'Missing plan');
 foreach(['admin'=>39,'sales_internal'=>34,'sales_external'=>29,'viewer'=>5,'disponent'=>6] as $code=>$count)checkPreview($r['roles'][$code]['allowed_actions']===$count,'Independent approved action count: '.$code);
 checkPreview($r['roles']['disponent']['actions']['action.offers.internal.send']['standard']===1&&$r['roles']['disponent']['actions']['action.offers.pdf.send']['standard']===0,'Disponent internal/customer distinction');
 checkPreview($r['roles']['viewer']['actions']['action.offers.pdf.open']['standard']===1&&$r['roles']['viewer']['actions']['action.offers.pdf.download']['standard']===0,'Viewer open/download distinction');
 checkPreview($r['roles']['sales_external']['object_scope']['standard']==='all_read','Confirmed external standard');
 checkPreview(count(array_filter($r['user_cohorts'],fn($x)=>$x['legacy_roles']===['sales_external','viewer']&&$x['tenant_roles']===['sales_external']))===1,'Multiple roles collapsed incorrectly');
 checkPreview(count(array_filter($r['user_cohorts'],fn($x)=>$x['account_status']==='active'&&$x['legacy_roles']===['sysadmin']&&$x['membership']===null))===1,'Global Sysadmin cohort missing');
 checkPreview($r['snapshot_sha256']===$preview->run('all_read')['snapshot_sha256'],'Stable preview changed');
 foreach(['own','all_write'] as $mode)checkPreview($preview->run($mode)['roles']['sales_external']['object_scope']['standard']===$mode,'Alternative mode ignored');
 try{$preview->run('guess');throw new LogicException('Invalid mode accepted');}catch(InvalidArgumentException){}
 $pdo->beginTransaction();try{$preview->run('all_read');throw new RuntimeException('Nested transaction accepted');}catch(LogicException){}checkPreview($pdo->inTransaction(),'Caller transaction ended');$pdo->rollBack();
 // Only this synthetic fixture writes the proposed values; preview has no write/apply method.
 $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'offers',0); INSERT INTO tenant_action_policies VALUES(1,'offers',0)");
 foreach($r['roles'] as $role){$id=$role['role_id'];$pdo->prepare("INSERT INTO tenant_role_permissions VALUES(1,?,'offers',?)")->execute([$id,$role['data_level']['standard']]);$pdo->prepare('INSERT INTO tenant_role_offer_scopes VALUES(1,?,?,1)')->execute([$id,$role['object_scope']['standard']]);foreach($role['actions'] as $action=>$values)$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(1,?,'offers',?,?)")->execute([$id,$action,$values['standard']]);}
 $prepared=$preview->run('all_read');checkPreview($prepared['missing']===['roles'=>0,'data_levels'=>0,'action_values'=>0,'object_scopes'=>0]&&$prepared['conflicts']===[],'Prepared repeat not neutral');
 $resolver=new OfferActionPermissionResolver($pdo);
 foreach([1,2,3,4,5,7] as $actor)checkPreview(!$resolver->resolve($actor,1,'action.offers.view')->permissionGranted,'Inactive defaults granted access');
 $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=1 AND scope_code='offers'");
 checkPreview(!$preview->run('all_read')['inactive_preparation_possible'],'Enabled scope not flagged');
 checkPreview(!$resolver->resolve(7,1,'action.offers.view')->permissionGranted,'Sysadmin bypassed disabled action policy');
 $pdo->exec("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=1 AND scope_code='offers'");
 foreach($r['roles'] as $role)foreach($role['actions'] as $action=>$values)checkPreview($resolver->resolve($role['role_id'],1,$action)->permissionGranted===(bool)$values['standard'],'195 proposed action values differ from resolver');
 checkPreview($resolver->resolve(7,1,'action.offers.edit')->permissionGranted&&!$resolver->resolve(6,1,'action.offers.edit')->permissionGranted,'Active/locked global Sysadmin');
 $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=1 AND scope_code='offers'; UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=1 AND scope_code='offers'; INSERT INTO tenant_user_action_overrides VALUES(3,1,'offers','action.offers.edit',0); UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=1 AND role_id=1 AND action_code='action.offers.edit'");
 $conflictBefore=$capture();$conflict=$preview->run('all_read');checkPreview(!$conflict['inactive_preparation_possible']&&in_array('action:admin:edit',$conflict['conflicts'],true),'Custom value silently overwritten');checkPreview($conflict['personal_overrides']['action_rows']===1&&$capture()===$conflictBefore,'Personal overrides lost');
 $pdo->exec("DELETE FROM tenant_role_offer_scopes WHERE role_id=3; INSERT INTO tenant_role_offer_scopes VALUES(1,3,'own',2)");checkPreview(in_array('object_scope:sales_external',$preview->run('all_read')['conflicts'],true),'Changed object scope hidden');
 echo "PASS: read-only preservation, 195 standards, inactive gates, three scopes, existing/multiple roles, global Sysadmin, conflicts and personal overrides.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
