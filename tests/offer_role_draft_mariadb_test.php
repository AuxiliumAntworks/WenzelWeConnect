<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


use App\Database\MigrationRunner;
use App\Tenancy\AccessLevel;
use App\Tenancy\TenantPermissionResolver;
foreach (['AccessLevel','PermissionDecision','TenantPermissionResolver','TenantPermissionAdministration','PermissionConflict','TenantPermissionPage','OfferActionCatalog','OfferRoleDraftCatalog','OfferRoleDraftService'] as $class) {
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

$database='weconnect_action_draft_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status ENUM('invited','active','locked','disabled') NOT NULL) ENGINE=InnoDB");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql','tenant-role-action-drafts.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel']; $g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships VALUES (1,$w,'active',NOW()),(2,$w,'active',NOW()),(3,$w,'active',NOW()),(1,$g,'active',NOW()),(2,$g,'active',NOW())");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES ($w,'offers',1),($w,'tenders',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_roles (id,tenant_id,code,name) VALUES (1,$w,'reader','Reader'),(2,$g,'foreign','Foreign'),(3,$w,'own','Own')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES (2,$w,1),(1,$w,3)");
    $service=new App\Tenancy\OfferRoleDraftService($pdo);
    $values=App\Tenancy\OfferRoleDraftCatalog::proposed('disponent');
    repairAssert(count($values)===39 && count(array_filter($values,fn($v)=>$v==='allow'))===6,'Disponent profile wrong');
    $deny=static function(callable $call): void {
        try{$call();}catch(DomainException){return;}throw new LogicException('Unauthorized draft access');
    };
    $deny(fn()=>$service->save(1,$w,1,0,$values));
    $pdo->exec("INSERT INTO tenant_permission_administrators VALUES (1,$w,'offers',3)");
    $service->save(1,$w,1,0,$values);
    repairAssert($service->load(1,$w,1)['revision']===1,'Draft not saved');
    repairAssert($service->load(1,$w,1)['decisions']===$values,'Decisions changed');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_role_permissions')->fetchColumn()===0,'Draft became operative grant');
    try{$service->save(1,$w,1,0,$values);throw new LogicException('Stale save accepted');}catch(App\Tenancy\PermissionConflict){}
    $deny(fn()=>$service->save(1,$w,3,0,$values));
    $deny(fn()=>$service->save(1,$w,2,0,$values));
    $deny(fn()=>$service->load(1,$g,2));
    foreach([array_diff_key($values,['edit'=>true]),$values+['unknown'=>'allow'],array_replace($values,['edit'=>['allow']])] as $invalid){
        try{$service->save(1,$w,1,1,$invalid);throw new LogicException('Invalid decisions accepted');}catch(InvalidArgumentException){}
    }
    foreach([
        ["UPDATE users SET status='locked' WHERE id=1","UPDATE users SET status='active' WHERE id=1"],
        ["UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w","UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"],
        ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w","UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
        ["UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w","UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w"],
        ['UPDATE tenant_permission_administrators SET max_access_level=2','UPDATE tenant_permission_administrators SET max_access_level=3']
    ] as [$off,$on]){$pdo->exec($off);$deny(fn()=>$service->save(1,$w,1,1,$values));$pdo->exec($on);}
    $pdo->exec("CREATE TRIGGER reject_draft_audit BEFORE INSERT ON tenant_role_action_draft_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try{$service->save(1,$w,1,1,array_replace($values,['edit'=>'deny']));throw new LogicException('Audit failure ignored');}catch(PDOException $e){repairAssert($e->getCode()==='45000','Unexpected database error');}
    repairAssert($service->load(1,$w,1)['revision']===1 && $service->load(1,$w,1)['decisions']['edit']==='allow','Audit rollback failed');
    repairAssert(count($service->load(1,$w,1)['history'])===1,'Audit count wrong');
    $pdo->exec('DROP TRIGGER reject_draft_audit');
    $service->save(1,$w,1,1,array_replace($values,['edit'=>'open']));
    repairAssert($service->load(1,$w,1)['revision']===2,'Open decision not persisted');
    echo "PASS: 39 actions, agreed Disponent defaults, no operative grants, delegation, self/foreign-role denial, revoked gates, stale version, validation, audit and rollback\n";
} finally {$pdo->exec('DROP DATABASE `'.$database.'`');}
