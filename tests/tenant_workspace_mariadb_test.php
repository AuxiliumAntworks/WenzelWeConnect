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
$database = 'weconnect_workspace_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');$pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");$pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    foreach(['tenant-foundation.sql','tenant-workspace.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,1,'active'),(1,2,'active'),(1,3,'active'),(2,1,'active'),(3,1,'active')");
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,0),(3,0)');
    $service=new App\Tenancy\TenantWorkspace($pdo);$session=[];
    $fails=static function(callable $fn,string $class):void{try{$fn();}catch(Throwable $e){repairAssert($e instanceof $class,'Unexpected '.$e::class);return;}throw new RuntimeException('Expected '.$class);};
    $state=$service->state(1,$session);repairAssert(count($state['available'])===1&&(int)$state['current']['id']===1,'Single tenant not displayed');
    $fails(function()use($service,&$session,$state){$service->select(1,2,$state['revision'],$session);},DomainException::class);
    // Additional releases exist only in this isolated, disposable test database.
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=2');
    $state=$service->state(1,$session);$old=$state['revision'];$service->select(1,2,$old,$session);
    repairAssert((int)$service->state(1,$session)['current']['id']===2,'Switch failed');
    $fails(function()use($service,&$session,$old){$service->select(1,1,$old,$session);},App\Tenancy\PermissionConflict::class);
    $fails(function()use($service,&$session){$service->requireCurrent(1,1,$session);},App\Tenancy\PermissionConflict::class);
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=2");
    repairAssert($service->state(1,$session)['current']===null,'Revoked membership retained');
    repairAssert($service->state(1,$session)['current']===null,'Silent fallback after revocation');
    $fresh=[];repairAssert((int)$service->state(2,$fresh)['current']['id']===1,'Other actor not isolated');
    $locked=[];repairAssert(!$service->state(3,$locked)['available'],'Locked account exposed tenants');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=2");
    $empty=[];repairAssert($service->state(1,$empty)['current']===null,'Multiple tenants silently selected');
    $newState=$service->state(1,$empty);$service->select(1,2,$newState['revision'],$empty);
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=2');repairAssert($service->state(1,$empty)['current']===null,'Revoked readiness retained');
    $reuse=$session;$forUser2=$service->state(2,$reuse);repairAssert($reuse['tenant_workspace']['actor']===2&&$forUser2['revision']!==$session['tenant_workspace']['revision'],'Actor context reused');
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=2');
    $wenzel=new App\Tenancy\TenantWorkspace($pdo,'weconnect.wenzel-logistics.com');
    $global=new App\Tenancy\TenantWorkspace($pdo,'weconnect.global-mind.at');
    $bound=[];$ws=$wenzel->state(1,$bound);
    repairAssert(count($ws['available'])===1&&(int)$ws['current']['id']===1,'Domain filter failed');
    $fails(function()use($wenzel,&$bound,$ws){$wenzel->select(1,2,$ws['revision'],$bound);},DomainException::class);
    $freshGlobal=[];$gs=$global->state(1,$freshGlobal);repairAssert((int)$gs['current']['id']===2,'Configured GlobalMind domain ignored');
    $noMembership=[];repairAssert($global->state(2,$noMembership)['current']===null,'Domain granted membership');
    $cross=$global->state(1,$bound);repairAssert((int)$cross['current']['id']===2&&$cross['revision']!==$ws['revision'],'Dedicated GlobalMind domain must replace old selection and revision');
    $fails(function()use($global,&$bound,$ws){$global->select(1,2,$ws['revision'],$bound);},App\Tenancy\PermissionConflict::class);
    $pdo->exec("UPDATE app_tenants SET entry_domain='new.example.test' WHERE id=2");
    repairAssert((int)$global->state(1,$freshGlobal)['current']['id']===2,'Dedicated GlobalMind domain lost explicit binding');
    $freshNew=[];$newHost=new App\Tenancy\TenantWorkspace($pdo,'new.example.test');
    repairAssert((int)$newHost->state(1,$freshNew)['current']['id']===2,'New configured domain not recognized');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=2");
    repairAssert($newHost->state(1,$freshNew)['current']===null,'Domain bypassed membership revocation');
    foreach(['unknown.example.test','weconnect.wenzel-logistics.com.evil.test'] as $host){$bad=[];repairAssert(!(new App\Tenancy\TenantWorkspace($pdo,$host))->state(1,$bad)['available'],'Unknown host fallback');}
    $pdo->exec("UPDATE app_tenants SET entry_domain='weconnect.wenzel-logistics.com' WHERE id=2; UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=2");
    $shared=[];$choice=$wenzel->state(1,$shared);
    repairAssert(count($choice['available'])===2&&$choice['current']===null,'Shared host silently selected tenant');
    $wenzel->select(1,2,$choice['revision'],$shared);
    repairAssert((int)$wenzel->state(1,$shared)['current']['id']===2,'Shared host selection failed');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=2");
    repairAssert($wenzel->state(1,$shared)['current']===null,'Shared host retained revoked membership');
    function csrf_field():string{return '<input type="hidden" name="_csrf" value="test">';}
    $view=new App\Views\ViewRenderer();$actor=1;$forms=[];
    $one=['available'=>[['id'=>1,'name'=>'Wenzel <test>']],'current'=>['id'=>1,'name'=>'Wenzel <test>'],'revision'=>'r'];
    $html=$view->render('tenancy/workspace-switch',['state'=>$one,'forms'=>[],'actor'=>1]);
    repairAssert(str_contains($html,'Wenzel &lt;test&gt;')&&!str_contains($html,'<form'),'Single tenant should be a safely escaped label');
    $two=$one;$two['available'][]=['id'=>2,'name'=>'Other'];$forms=[1=>['context'=>'one','signature'=>'s1'],2=>['context'=>'two','signature'=>'s2']];
    $html=$view->render('tenancy/workspace-switch',['state'=>$two,'forms'=>$forms,'actor'=>1]);
    repairAssert(substr_count($html,'data-tenant-switch-form')===2&&str_contains($html,'Arbeitsmandant wählen'),'Multi-tenant selector missing');
    echo "Workspace: membership/readiness/account gates, switching, stale tabs, revoked access, actor binding and single/multiple header presentation passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');}
