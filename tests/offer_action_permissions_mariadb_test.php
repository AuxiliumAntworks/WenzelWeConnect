<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','OfferActionCatalog','OfferRoleDraftCatalog','ActionPermissionDecision','OfferActionPermissionResolver'] as $class) {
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
$database = 'weconnect_actions_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships (user_id,tenant_id,status) VALUES (1,$w,'active'),(1,$g,'active'),(2,$w,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes (tenant_id,scope_code,is_enabled) VALUES ($w,'offers',1),($g,'offers',1),($w,'tenders.documents',1),($w,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Leser'),(2,$w,'writer','Bearbeiter'),(3,$g,'reader','Leser')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,1,'offers',2),($w,2,'offers',3),($g,3,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,1),(1,$w,2),(1,$g,3)");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES ($w,'offers',0),($g,'offers',1),($w,'tenders',1)");
    $resolver=new App\Tenancy\OfferActionPermissionResolver($pdo);
    $check=static fn(string $action='action.offers.edit',int $user=1,int $tenant=0)=>$resolver->resolve($user,$tenant?:$w,$action);
    repairAssert(!$check()->permissionGranted && !$check()->scopeAccessible,'Disabled policy allowed access');
    $pdo->exec("UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'");
    repairAssert(!$check()->permissionGranted && $check()->reason==='action_not_granted','Write level implicitly granted edit');
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.edit',0),($w,2,'offers','action.offers.edit',1),($g,3,'offers','action.offers.edit',1)");
    repairAssert($check()->permissionGranted && count($check()->roleSources)===2,'Highest action role not combined with data level');
    repairAssert(!$check('action.offers.edit',1,$g)->permissionGranted,'Info level allowed edit');
    repairAssert(!$check('action.offers.pdf.send')->permissionGranted,'Edit grant leaked to send');
    repairAssert(!$check('action.offers.edit',2)->permissionGranted,'Membership alone allowed action');
    repairAssert(!$check('action.offers.edit',3)->scopeAccessible,'Missing membership accepted');
    repairAssert(!$check('action.offers.edit',0)->permissionGranted,'Invalid identity accepted');
    foreach(['edit','action.offers.EDIT','action.offers.unknown','action.customers.edit',"action.offers.edit' OR 1=1"] as $bad){
        try{$resolver->resolve(1,$w,$bad);throw new LogicException('Unknown action accepted');}catch(InvalidArgumentException){}
    }
    foreach([0,1,2,3] as $dataLevel){
        $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w");
        $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES (1,$w,'offers',$dataLevel)");
        foreach([null,false,true] as $override){
            $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w");
            if($override!==null)$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES (1,$w,'offers','action.offers.edit',".(int)$override.")");
            $d=$check();repairAssert($d->override===$override && $d->permissionGranted===($dataLevel===3 && $override!==false),'Action/data override precedence failed');
        }
    }
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$w");
    repairAssert($check()->permissionGranted,'Override removal did not restore role');
    $pdo->exec("DELETE FROM tenant_role_action_permissions WHERE tenant_id=$w");
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES (1,$w,'offers','action.offers.edit',1)");
    repairAssert($check()->permissionGranted,'Personal allow ineffective');
    foreach([
        ["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w","UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'","UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'"],
        ["UPDATE tenant_action_policies SET is_enabled=0 WHERE tenant_id=$w AND scope_code='offers'","UPDATE tenant_action_policies SET is_enabled=1 WHERE tenant_id=$w AND scope_code='offers'"]
    ] as [$off,$on]){$pdo->exec($off);repairAssert(!$check()->permissionGranted,'Personal allow bypassed revoked gate');$pdo->exec($on);}
    $pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND tenant_id=$w");
    // Test every approved role/action combination in an isolated fixture.
    $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w");
    $roleInsert=$pdo->prepare('INSERT INTO tenant_roles (tenant_id,code,name) VALUES (?,?,?)');
    $actionInsert=$pdo->prepare('INSERT INTO tenant_role_action_permissions VALUES (?,?,?,?,?)');
    foreach(App\Tenancy\OfferRoleDraftCatalog::ROLES as $code=>$name){
        $roleInsert->execute([$w,$code,$name]);$role=(int)$pdo->lastInsertId();
        $level=$code==='viewer'?2:3;
        $pdo->exec("INSERT INTO tenant_role_permissions VALUES ($w,$role,'offers',$level)");
        $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,$role)");
        $standards=App\Tenancy\OfferRoleDraftCatalog::proposed($code);
        foreach($standards as $key=>$decision)$actionInsert->execute([$w,$role,'offers','action.offers.'.$key,(int)($decision==='allow')]);
        foreach($standards as $key=>$decision){
            $d=$check('action.offers.'.$key);
            repairAssert($d->permissionGranted===($decision==='allow'),$code.' / '.$key.' differs from approved standard');
        }
        $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=$role");
        repairAssert(!$check()->permissionGranted,'Role removal not observed');
    }
    // A legacy/global name must not grant a new-model bypass.
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (999,$w,'sysadmin','Sysadmin')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (1,$w,999)");
    repairAssert(!$check()->permissionGranted,'Sysadmin name granted implicit access');
    // Composite FK forbids cross-tenant role grants; CHECK forbids non-boolean states.
    try{$actionInsert->execute([$w,3,'offers','action.offers.view',1]);throw new LogicException('Foreign role accepted');}catch(PDOException){}
    try{$actionInsert->execute([$w,999,'offers','action.offers.view',2]);throw new LogicException('Non-boolean accepted');}catch(PDOException){}
    echo "PASS: 195 approved role/action combinations; write alone denied, action/data overrides, no bypass, tenant gates, revocations, exact keys, role removal and schema constraints\n";
} finally {$pdo->exec('DROP DATABASE `'.$database.'`');}
