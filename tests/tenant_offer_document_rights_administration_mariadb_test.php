<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','ActionPermissionDecision','OfferActionPermissionResolver','OfferObjectScope','OfferObjectPermission','TenantOfferReader','TenantPermissionPage','PermissionConflict','OfferScopeSettings'] as $class) {
    require_once dirname(__DIR__).'/app/Tenancy/'.$class.'.php';
}

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database='weconnect_doc_rights_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
$checks=[];
$check=static function(bool $value,string $name)use(&$checks):void{repairAssert($value,$name);$checks[]=$name;};
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20),name VARCHAR(190),username VARCHAR(190)) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'active','Delegate','delegate'),(2,'active','Target','target'),(3,'active','Sysadmin','sys'),(4,'active','Superadmin','super'),(5,'locked','Locked','locked')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'superadmin','Superadmin'); INSERT INTO user_roles VALUES(3,1),(4,2),(5,1)");
    foreach(['340_tenant_administration.sql','343_tenant_sysadmin_administration.sql','453_tenant_document_action_permission_audit.sql'] as $file) {
        foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/'.$file)) as $sql)$pdo->exec($sql);
    }
    $ids=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);$w=(int)$ids['wenzel'];$g=(int)$ids['globalmind'];
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(2,$w,'active'),(2,$g,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'offers',1),($g,'offers',0)");
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES(1,$w,'offers',3)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'target','Target'),(2,$w,'own','Own'),(3,$g,'foreign','Foreign')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1),(1,$w,2)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'offers',3)");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES($w,'offers',1)");
    $service=new App\Tenancy\TenantOfferCustomerDocumentAdministration($pdo);
    $legacy=new App\Tenancy\OfferActionAdministration($pdo);
    $resolver=new App\Tenancy\OfferActionPermissionResolver($pdo);
    $all=array_fill_keys(array_keys(App\Tenancy\TenantOfferCustomerDocumentActionCatalog::LABELS),'inherit');
    $state=static function()use($pdo):string{
        $state=[];foreach(['app_tenants','user_tenant_memberships','tenant_roles','tenant_user_roles','tenant_permission_scopes','tenant_permission_administrators','tenant_action_policies','tenant_role_action_permissions','tenant_user_action_overrides','tenant_action_permission_audit','tenant_document_action_permission_audit'] as $table){$rows=$pdo->query('SELECT * FROM '.$table)->fetchAll();sort($rows);$state[$table]=$rows;}return json_encode($state,JSON_THROW_ON_ERROR);
    };
    $deny=static function(callable $fn,string $name,string $type=DomainException::class)use($pdo,$state,$check):void{
        $before=$state();$caught=false;try{$fn();}catch(Throwable $error){repairAssert($error instanceof $type,$name.': unexpected '.$error::class.' '.$error->getMessage());$caught=true;}
        $check($caught&&!$pdo->inTransaction()&&$before===$state(),$name);
    };
    $save=static function(array $values,string $type='role',int $subject=1,int $actor=1,int $tenant=0)use($service,$w):void{
        $tenant=$tenant?:$w;$panel=$service->load($actor,$tenant,$type,$subject);$service->save($actor,$tenant,$type,$subject,$panel['version'],$values);
    };
    $before=$state();$panel=$service->load(1,$w,'role',1);
    $check($panel['decisions']===$all&&$panel['history']===[]&&$before===$state()&&!$pdo->inTransaction(),'read-only default snapshot');
    $check(count($service->contexts(1))===1&&count($service->contexts(3))===3,'delegated and global contexts');
    $save($all);$check($state()===$before,'no-op has no audit or writes');
    $ten=$panel['decisions'];unset($ten['documents.delivery.reconcile']);
    $tenVersion=hash('sha256',json_encode($ten,JSON_THROW_ON_ERROR).':0');
    $service->save(1,$w,'role',1,$tenVersion,array_replace($ten,['documents.edit'=>'allow']));
    $check($service->load(1,$w,'role',1)['decisions']['documents.delivery.reconcile']==='inherit','open ten-right save leaves new grant inherited');
    $save(array_replace($all,['documents.delivery.reconcile'=>'allow']));
    $current=$service->load(1,$w,'role',1);$ten=$current['decisions'];unset($ten['documents.delivery.reconcile']);
    $tenVersion=hash('sha256',json_encode($ten,JSON_THROW_ON_ERROR).':'.$current['history'][0]['id']);
    $service->save(1,$w,'role',1,$tenVersion,array_replace($ten,['documents.edit'=>'allow']));
    $check($service->load(1,$w,'role',1)['decisions']['documents.delivery.reconcile']==='allow','ten-right compatibility preserves existing new grant');
    $deny(fn()=>$service->save(1,$w,'role',1,$tenVersion,$ten),'stale ten-right save conflicts',App\Tenancy\PermissionConflict::class);
    $save($all);
    $legacyOpen=$legacy->load(1,$w,'role',1);
    foreach(array_keys($all) as $key){
        $save(array_replace($all,[$key=>'allow']));
        $check($resolver->resolve(2,$w,'action.offers.'.$key)->permissionGranted,'independent grant '.$key);
        foreach(array_keys($all) as $other)if($other!==$key)repairAssert(!$resolver->resolve(2,$w,'action.offers.'.$other)->permissionGranted,'Other action leaked');
    }
    $check($legacy->load(1,$w,'role',1)['version']===$legacyOpen['version'],'document edits preserve open 39-action version');
    $docOpen=$service->load(1,$w,'role',1);
    $legacyValues=array_replace($legacyOpen['decisions'],['view'=>'allow']);
    $legacy->save(1,$w,'role',1,$legacyOpen['version'],$legacyValues);
    $check($service->load(1,$w,'role',1)['version']===$docOpen['version'],'39-action edits preserve open document version');
    $save(array_fill_keys(array_keys($all),'allow'));
    $check($legacy->load(1,$w,'role',1)['decisions']===$legacyValues,'document save preserves all existing offer grants');
    $save(array_replace($all,['documents.send.internal'=>'deny']),'user',2);
    $check(!$resolver->resolve(2,$w,'action.offers.documents.send.internal')->permissionGranted,'personal deny overrides role allow');
    $save($all,'user',2);
    $check($resolver->resolve(2,$w,'action.offers.documents.send.internal')->permissionGranted,'inherit removes personal override');
    $save($all);$save(array_replace($all,['documents.edit'=>'allow']),'user',2);
    $check($service->load(1,$w,'user',2)['effective']['documents.edit'],'personal allow effective with write data');
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND role_id=1");
    $check(!$service->load(1,$w,'user',2)['effective']['documents.edit'],'action allow does not replace data write level');
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1");
    $deny(fn()=>$service->load(1,$g,'role',3),'foreign tenant denied');
    $deny(fn()=>$service->load(1,$w,'role',3),'foreign role denied');
    foreach([2,4,5] as $actor)$deny(fn()=>$service->load($actor,$w,'role',1),'no admin access '.$actor);
    $deny(fn()=>$save($all,'user',1),'own user protected');
    $deny(fn()=>$save($all,'role',2),'own role protected');
    $deny(fn()=>$service->load(1,$w,'unknown',1),'invalid target type',InvalidArgumentException::class);
    $deny(fn()=>$service->load(0,$w,'role',1),'invalid actor',InvalidArgumentException::class);
    foreach([array_diff_key($all,['documents.edit'=>true]),$all+['view'=>'allow'],array_replace($all,['documents.edit'=>['allow']]),array_replace($all,['documents.edit'=>'open'])] as $i=>$bad){
        $deny(fn()=>$service->save(1,$w,'role',1,$docOpen['version'],$bad),'invalid decision set '.$i,InvalidArgumentException::class);
    }
    $deny(fn()=>$service->save(1,$w,'role',1,'invalid',$all),'invalid version',InvalidArgumentException::class);
    $pdo->beginTransaction();$caught=false;try{$service->load(1,$w,'role',1);}catch(LogicException){$caught=true;}
    $check($caught&&$pdo->inTransaction(),'read respects caller transaction');$pdo->rollBack();
    $pdo->beginTransaction();$caught=false;try{$service->save(1,$w,'role',1,$docOpen['version'],$all);}catch(LogicException){$caught=true;}
    $check($caught&&$pdo->inTransaction(),'write respects caller transaction');$pdo->rollBack();
    foreach([
        ["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w","UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w","UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w"],
        ["UPDATE tenant_permission_administrators SET max_access_level=2","UPDATE tenant_permission_administrators SET max_access_level=3"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w"]
    ] as $i=>[$off,$on]){
        $open=$service->load(1,$w,'user',2);$pdo->exec($off);
        $deny(fn()=>$service->save(1,$w,'user',2,$open['version'],$all),'live revocation at save '.$i);$pdo->exec($on);
    }
    // Independent connection changes after an already loaded form.
    $other=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $otherService=new App\Tenancy\TenantOfferCustomerDocumentAdministration($other);
    $open=$service->load(1,$w,'role',1);$peer=$otherService->load(1,$w,'role',1);
    $otherService->save(1,$w,'role',1,$peer['version'],array_replace($all,['documents.edit'=>'allow']));
    $deny(fn()=>$service->save(1,$w,'role',1,$open['version'],$all),'second connection stale write rejected',App\Tenancy\PermissionConflict::class);
    $open=$service->load(1,$w,'role',1);$save($all);$save($open['decisions']);
    $deny(fn()=>$service->save(1,$w,'role',1,$open['version'],$all),'changed and restored values still invalidate version',App\Tenancy\PermissionConflict::class);
    $before=$state();$same=$service->load(1,$w,'role',1);$service->save(1,$w,'role',1,$same['version'],array_reverse($same['decisions'],true));
    $check($before===$state(),'reordered unchanged decisions remain no-op');
    $pdo->exec("CREATE TRIGGER reject_doc_audit BEFORE INSERT ON tenant_document_action_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $deny(fn()=>$save($all),'audit failure rolls all grants back',PDOException::class);$pdo->exec('DROP TRIGGER reject_doc_audit');
    $before=$state();foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/453_tenant_document_action_permission_audit.sql')) as $sql)$pdo->exec($sql);
    $check($before===$state(),'additive migration repeat preserves data');
    $migrationDir=$runtime.'/doc-rights-migration-'.bin2hex(random_bytes(6));mkdir($migrationDir,0700);
    try {
        copy(dirname(__DIR__).'/_database/migrations/453_tenant_document_action_permission_audit.sql',$migrationDir.'/453_tenant_document_action_permission_audit.sql');
        $runner=new MigrationRunner($pdo,$migrationDir);
        $check(count($runner->migrate())===1&&$runner->migrate()===[],'migration runner records additive migration once');
    } finally {unlink($migrationDir.'/453_tenant_document_action_permission_audit.sql');rmdir($migrationDir);}
    $c=(int)$ids['wecombi'];$pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(4,$c,'new','New')");
    $before=$state();$empty=$service->load(3,$c,'role',4);
    $check($before===$state()&&$empty['decisions']===$all,'Sysadmin read without scope creates nothing');
    $pdo->exec("CREATE TRIGGER reject_doc_audit BEFORE INSERT ON tenant_document_action_permission_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $deny(fn()=>$save(array_replace($all,['documents.edit'=>'allow']),'role',4,3,$c),'audit failure also rolls new scope and policy back',PDOException::class);
    $pdo->exec('DROP TRIGGER reject_doc_audit');
    $save(array_replace($all,['documents.edit'=>'allow']),'role',4,3,$c);
    $check((int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=$c")->fetchColumn()===0&&(int)$pdo->query("SELECT is_enabled FROM tenant_action_policies WHERE tenant_id=$c")->fetchColumn()===0,'missing scope and policy created disabled');
    $save(array_replace($all,['documents.upload'=>'allow']),'role',3,3,$g);
    $check((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=3')->fetchColumn()===0,'Sysadmin never receives membership');
    $check((int)$pdo->query("SELECT access_enabled FROM app_tenants WHERE id=$g")->fetchColumn()===0&&(int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=$g AND scope_code='offers'")->fetchColumn()===0&&(int)$pdo->query("SELECT is_enabled FROM tenant_action_policies WHERE tenant_id=$g")->fetchColumn()===0,'Sysadmin setup leaves operating gates disabled');
    $history=$service->load(3,$g,'role',3)['history'];
    $check((int)$history[0]['actor_id']===3&&json_decode($history[0]['after_decisions'],true)['documents.upload']==='allow','nonmember Sysadmin audited as actual actor');
    $save(array_replace($all,['documents.edit'=>'allow']),'role',2,3);
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'active'); INSERT INTO tenant_user_roles VALUES(3,$w,2)");
    $save(array_replace($all,['documents.edit'=>'deny']),'role',2,3);
    $save(array_replace($all,['documents.edit'=>'deny']),'user',3,3);
    $check($service->load(3,$w,'user',3)['effective']['documents.edit'],'Sysadmin own management and personal denial exception');
    $open=$service->load(3,$w,'role',1);$other->exec('DELETE FROM user_roles WHERE user_id=3');
    $deny(fn()=>$service->save(3,$w,'role',1,$open['version'],$all),'Sysadmin revocation across connections');
    $pdo->exec('INSERT INTO user_roles VALUES(3,1)');$pdo->exec("UPDATE users SET status='locked' WHERE id=3");
    $deny(fn()=>$service->save(3,$w,'role',1,$open['version'],$all),'Sysadmin account lock at write');
    $pdo->exec("UPDATE users SET status='active' WHERE id=3");
    for($i=0;$i<22;$i++)$save(array_replace($all,['documents.edit'=>$i%2?'allow':'deny']));
    $panel=$service->load(1,$w,'role',1);
    $check(count($panel['history'])===20&&(int)$panel['history'][0]['id']>(int)$panel['history'][19]['id'],'last 20 document changes newest first');
    $check(count($legacy->load(1,$w,'role',1)['history'])===1,'document audits do not displace original action history');
    $check(count(App\Tenancy\OfferRoleDraftCatalog::ACTIONS)===39,'existing role draft catalog unchanged');
    $check(!$pdo->inTransaction(),'no transaction left open');
    echo json_encode(['passed'=>$checks,'count'=>count($checks),'native_mariadb'=>true,'separate_connections'=>true,'production_changes'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
