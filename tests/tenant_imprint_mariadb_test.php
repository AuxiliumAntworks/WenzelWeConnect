<?php
declare(strict_types=1);
// No .env or production bootstrap; socket-only synthetic instance and disposable DB.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-imprint';
check(!is_link($runtime) && fileowner($runtime)===$uid, 'Unsafe runtime');
check(trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Wrong marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir dir,@@skip_networking isolated,@@event_scheduler events')->fetch(PDO::FETCH_ASSOC);
check(realpath($server['dir'])===realpath($runtime.'/data') && (int)$server['isolated']===1 && $server['events']==='OFF','Not isolated');
$db='weconnect_imprint_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))");
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
    $pdo->exec('INSERT INTO user_roles VALUES(2,1),(4,2)');
    foreach(['tenant-foundation.sql','tenant-workspace.sql','tenant-domains.sql','tenant-shared-entry-domains.sql'] as $file) {
        foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1),(2,1),(3,1)');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,1,'active'),(1,2,'active'),(3,1,'active')");
    $pdo->exec('CREATE TABLE tenant_company_contacts(tenant_id INT PRIMARY KEY,central_json LONGTEXT)');
    $put=$pdo->prepare('INSERT INTO tenant_company_contacts VALUES(?,?)');
    $put->execute([1,json_encode(['company_name'=>'Mandant Eins','country'=>'AT','uid'=>'AT-ONE','legal_notes'=>"Vertretung Eins\nZweite Zeile",'website'=>'https://example.test','email'=>'office@example.test'])]);
    $put->execute([2,json_encode(['company_name'=>'Mandant Zwei','uid'=>'AT-TWO','website'=>'javascript:alert(1)','email'=>"mail@example.test\r\nBcc:bad@example.test"])]);
    $service=new App\Services\TenantImprintService($pdo);
    $workspace=new App\Tenancy\TenantWorkspace($pdo);
    $session=[];
    check($service->current(1,$session)===null,'No implicit cross-tenant default');
    $select=static function(int $actor,int $tenant,array &$s)use($workspace):void { $state=$workspace->state($actor,$s);$workspace->select($actor,$tenant,$state['revision'],$s); };
    $select(1,1,$session);$one=$service->current(1,$session);
    check($one['details']['uid']==='AT-ONE' && $one['details']['country']==='Österreich','Own company/country');
    check($one['website_url']==='https://example.test' && $one['email_url']==='mailto:office@example.test','Safe contact links');
    $_GET=['tenant'=>2];check($service->current(1,$session)['tenant_id']===1,'URL must not override workspace');
    $select(1,2,$session);$two=$service->current(1,$session);
    check($two['details']['uid']==='AT-TWO' && $two['details']['legal_notes']==='','No fallback to other tenant');
    check($two['website_url']==='' && $two['email_url']==='','Unsafe links suppressed');
    $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=2");
    check($service->current(1,$session)===null,'Revoked membership');
    $admin=[];$select(2,3,$admin);$empty=$service->current(2,$admin);
    check($empty['tenant_id']===3 && $empty['details']['company_name']==='','Sysadmin without membership; empty tenant stays empty');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=2");check($service->current(2,$admin)===null,'Locked sysadmin');
    $pdo->exec("UPDATE users SET status='active' WHERE id=2");$select(2,2,$admin);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=2');check($service->current(2,$admin)===null,'Role revocation live');
    $locked=[];check($service->current(3,$locked)===null,'Locked member');
    $super=[];check($service->current(4,$super)===null,'Superadmin has no extra grant');
    $select(1,1,$session);$pdo->exec('UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=1');check($service->current(1,$session)===null,'Technical release');
    $pdo->exec('UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=1');
    $_SERVER['HTTP_HOST']='unknown-imprint.invalid';check($service->current(1,$session)===null,'Unknown domain blocked');unset($_SERVER['HTTP_HOST']);
    $router=require dirname(__DIR__).'/app/Http/routes.php';
    $routes=(new ReflectionProperty($router,'routes'))->getValue($router);
    $route=$routes['GET']['/system/impressum'];
    check($route['access']===App\Http\Router::LOGIN && $route['handler']===[App\Http\Controller\ImprintController::class,'index'],'Authenticated declarative controller');
    check(!isset($routes['POST']['/system/impressum']),'No write route');
    echo "Imprint: tenant isolation, workspace, revocation, global Sysadmin, locked accounts, domains, empty data, safe URLs and route passed.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`'); }
