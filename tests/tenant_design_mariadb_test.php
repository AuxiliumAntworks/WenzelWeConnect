<?php
declare(strict_types=1);
ob_start();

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
$database = 'weconnect_design_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users (id INT UNSIGNED PRIMARY KEY,status VARCHAR(20) NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked'),(4,'active')");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(50),name VARCHAR(50)); CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED); INSERT INTO roles VALUES(1,'sysadmin','SYSADMIN'); INSERT INTO user_roles VALUES(4,1)");
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/tenant-foundation.sql')) as $sql)$pdo->exec($sql);
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/344_tenant_design_patterns.sql');
    foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_design_permissions')->fetchColumn()===0,'Migration granted access');
    $s=$pdo->prepare('REPLACE INTO tenant_design_profiles(scope_id,tenant_id,values_json) VALUES(?,?,?)');
    $s->execute([0,null,json_encode(App\Tenancy\TenantDesignCatalog::defaults())]);
    $s->execute([1,1,json_encode(['color_primary'=>'#123456'])]);$s->execute([2,2,'{}']);
    $pdo->exec('INSERT INTO tenant_design_permissions VALUES(1,0,1),(1,1,1),(1,2,1),(2,1,0),(3,1,1)');
    $service=new App\Tenancy\TenantDesignService($pdo);
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class);return;}throw new RuntimeException('Expected '.$class);};
    repairAssert(count($service->contexts(4))>=3,'Sysadmin cannot see all profiles');
    $service->authorize(4,0,true);
    $service->authorize(4,2,true);
    $pdo->exec('DELETE FROM tenant_design_profiles WHERE scope_id=3');
    repairAssert($service->load(4,3)['own']===[],'New tenant profile not initialized');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    $fails(fn()=>$service->authorize(4,2,true),DomainException::class);
    repairAssert($service->patternScope(2,null)===1,'Tenant-only reader cannot enter');
    repairAssert($service->patternScope(1,null)===1,'Default is not a tenant');
    repairAssert($service->patternScope(1,'0')===0,'Explicit base unavailable');
    repairAssert($service->patternScope(1,'2')===2,'Explicit tenant lost');
    $fails(fn()=>$service->patternScope(2,'0'),DomainException::class);
    $fails(fn()=>$service->patternScope(2,'2'),DomainException::class);
    $fails(fn()=>$service->patternScope(3,null),DomainException::class);
    foreach (['-1','1x','',[], '9999999999999999999999999'] as $invalid) $fails(fn()=>$service->patternScope(1,$invalid),InvalidArgumentException::class);
    foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
    repairAssert($service->load(1,1)['effective']['color_primary']==='#123456','Own value missing');
    repairAssert($service->load(1,2)['effective']['color_primary']==='#82BC21','Base inheritance failed');
    $fails(fn()=>$service->load(2,2),DomainException::class);
    $fails(fn()=>$service->load(3,1),DomainException::class);
    $fails(fn()=>$service->save(2,1,'0:0',[],'Forbidden'),DomainException::class);
    $fails(fn()=>$service->copy(2,1,0,['colors']),DomainException::class);
    $copy=$service->copy(1,2,1,['colors']);
    repairAssert(!array_key_exists('logo',$copy['values']),'Logo copied without selection');
    $service->save(1,2,'0:0',$copy['values'],'Copy',$copy);
    $service->save(1,1,'0:0',['color_primary'=>'#654321'],'Source edit');
    repairAssert($service->load(1,2)['effective']['color_primary']==='#123456','Copy remains linked to source');
    $fails(fn()=>$service->save(1,2,'1:0',$copy['values'],'Stale source',$copy),App\Tenancy\PermissionConflict::class);
    $fails(fn()=>$service->save(1,1,'0:0',[],'Stale target'),App\Tenancy\PermissionConflict::class);
    $base=App\Tenancy\TenantDesignCatalog::defaults();$base['color_primary']='#AABBCC';
    // ZM-2c (Nutzerentscheidung 30.11.2026): Grundwerte pflegt ausschließlich der Sysadmin, auch mit Grundwert-Schreibrecht nicht.
    $fails(fn()=>$service->save(1,0,'0:0',$base,'Base edit'),DomainException::class);
    $pdo->exec('INSERT INTO user_roles VALUES(4,1)');$service->save(4,0,'0:0',$base,'Base edit');$pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    $fails(fn()=>$service->save(1,1,'1:0',[],'Stale base'),App\Tenancy\PermissionConflict::class);
    $service->save(1,1,'1:1',[],'Inherit');
    repairAssert($service->load(1,1)['effective']['color_primary']==='#AABBCC','Reset to base failed');
    $history=(int)$pdo->query("SELECT id FROM tenant_design_history WHERE scope_id=2 ORDER BY id LIMIT 1")->fetchColumn();
    $old=$service->restore(1,2,$history);repairAssert($old['color_primary']==='#123456','Restore values wrong');
    $fails(fn()=>$service->restore(1,1,$history),DomainException::class);
    $fails(fn()=>App\Tenancy\TenantDesignCatalog::validate(['color_primary'=>'red; display:none']),InvalidArgumentException::class);
    $fails(fn()=>App\Tenancy\TenantDesignCatalog::validate(['color_danger'=>'#000000']),InvalidArgumentException::class);
    $fails(fn()=>App\Tenancy\TenantDesignCatalog::validate(['font_family'=>'evil;url(x)']),InvalidArgumentException::class);
    $fails(fn()=>App\Tenancy\TenantDesignCatalog::logo('<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.invalid/logo"/></svg>','image/svg+xml'),InvalidArgumentException::class);
    $logo=App\Tenancy\TenantDesignCatalog::logo('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>','image/svg+xml');
    $service->save(1,1,'2:1',['logo'=>$logo],'Logo');
    $logoCopy=$service->copy(1,2,1,['logo']);$service->save(1,2,'1:1',$logoCopy['values'],'Logo copy',$logoCopy);
    repairAssert($service->load(1,2)['effective']['logo']===$logo,'Explicit logo copy failed');
    $pdo->exec("CREATE TRIGGER design_audit_failure BEFORE INSERT ON tenant_design_history FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Test audit failure'");
    $fails(fn()=>$service->save(1,1,'3:1',[],'Rollback'),PDOException::class);
    repairAssert($service->load(1,1)['effective']['logo']===$logo,'Audit failure did not roll back');
    $pdo->exec('DROP TRIGGER design_audit_failure');
    $pending=$service->copy(1,2,1,['colors']);$pdo->exec('DELETE FROM tenant_design_permissions WHERE user_id=1 AND scope_id=1');
    $fails(fn()=>$service->save(1,2,'2:1',$pending['values'],'Revoked source',$pending),DomainException::class);
    // Browser-disabled inherited inputs are absent from the POST, not copied as own values.
    $pdo->exec('INSERT INTO user_roles VALUES(4,1)');
    repairAssert($service->contexts(4)[0]['name']==='Grundwert','Base tab label/order wrong');
    repairAssert($service->edit(4,2,[],[])===[],'Fully inherited form cannot be submitted');
    $partial=$service->edit(4,2,['color_primary'=>'#AABBCC','pdf_header_text'=>''],['color_primary','pdf_header_text']);
    repairAssert($partial===['color_primary'=>'#AABBCC','pdf_header_text'=>''],'Explicit empty/same-as-base values were lost');
    $fails(fn()=>$service->edit(4,2,[],['color_primary']),InvalidArgumentException::class);
    $fails(fn()=>$service->edit(4,0,[],[]),InvalidArgumentException::class);
    $service->save(4,2,$service->load(4,2)['version'],$partial,'Explicit values equal to base');
    $base['color_primary']='#112233';$base['pdf_header_text']='New inherited header';
    $service->save(4,0,$service->load(4,0)['version'],$base,'Change inherited defaults');
    $after=$service->load(4,2);
    repairAssert($after['effective']['color_primary']==='#AABBCC' && $after['effective']['pdf_header_text']==='','Own values accidentally followed base');
    $service->save(4,2,$after['version'],[],'Restore live inheritance');
    repairAssert($service->load(4,2)['effective']['color_primary']==='#112233','Inheritance did not resume');
    $stale=$service->load(4,2)['version'];
    $pdo->exec("UPDATE users SET status='locked' WHERE id=4");
    $fails(fn()=>$service->save(4,2,$stale,[],'Locked sysadmin'),DomainException::class);
    $pdo->exec("UPDATE users SET status='active' WHERE id=4");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=4');
    $fails(fn()=>$service->save(4,2,$stale,[],'Revoked sysadmin'),DomainException::class);
    require __DIR__.'/support/tenant_menu_service_cases.php';
    require __DIR__.'/support/tenant_design_controller_cases.php';
    echo "Tenant design: inheritance, permissions, independent copying, explicit logos, restore, conflicts, revocation, validation and audit rollback passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
