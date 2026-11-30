<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static bool $admin=false; public static function isSuperadmin(): bool { return self::$admin; } }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    require __DIR__.'/support/mail_log_isolation.php';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) { throw new DomainException('login'); } }
    function page_start(...$args): void {}
    function current_user_id(): ?int { return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null; }
    function page_end(): void {}
    function page_back_action(...$args): void {}
    function controllerCheck(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $controller = new App\Http\Controller\MailLogController();
    foreach (['index','show','attachment'] as $action) {
        $GLOBALS['loggedIn']=false;
        try { $controller->$action(); throw new LogicException('Login guard missing'); } catch (DomainException) {}
        $GLOBALS['loggedIn']=true;
        controllerCheck(str_contains($controller->$action(),'Superadmins') && http_response_code() === 403,'Role guard '.$action);
    }
    $router = require __DIR__.'/../app/Http/routes.php';
    $routes = (new ReflectionProperty($router,'routes'))->getValue($router);
    foreach ([''=>'index','/show'=>'show','/attachment'=>'attachment'] as $suffix=>$action) {
        $path='/system/settings/mail-log'.$suffix;
        controllerCheck($routes['GET'][$path]['access'] === App\Http\Router::SUPERADMIN && $routes['GET'][$path]['handler'] === [get_class($controller),$action] && !isset($routes['POST'][$path]), 'Read-only protected route');
    }
    $pdo=new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE mail_logs(id INTEGER PRIMARY KEY,log_key TEXT,tenant_id INTEGER,subject TEXT,recipients TEXT,from_email TEXT,status TEXT)');
    // GM-5 (28.11.2026): user 7 is an active sysadmin, user 8 a superadmin without sysadmin role.
    $pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,status TEXT)"); $pdo->exec("CREATE TABLE roles(id INTEGER PRIMARY KEY,code TEXT,name TEXT)");
    $pdo->exec("CREATE TABLE user_roles(user_id INTEGER,role_id INTEGER)");
    $pdo->exec("INSERT INTO users VALUES(7,'active'),(8,'active')"); $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
    $pdo->exec("INSERT INTO user_roles VALUES(7,1),(8,2)"); $_SESSION['user_id']=7;
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $log=new App\Services\MailLogService(indexWriter:static function(array $r)use($pdo):void {
        $pdo->prepare('INSERT OR REPLACE INTO mail_logs(id,log_key,tenant_id) VALUES(1,?,2)')->execute([$r['log_key']]);
    });
    $log->send(new App\Services\MailMessage('to@example.test','<script>subject</script>','<img src="https://tracking.invalid/pixel"><script>window.pwned=1</script><p>Hello</p>',
        'sender@example.test','','','cc@example.test','bcc@example.test',true,[['name'=>'<img onerror=bad>.bin','mime'=>'text/html','content'=>"binary\0\xff"]],'attachments'),'php_mail',static fn()=>true);
    App\Auth\Auth::$admin=true; $_GET=['id'=>'1'];
    $html=$controller->show();
    controllerCheck(str_contains($html,'bcc@example.test') && str_contains($html,'&lt;script&gt;'), 'Full data safely escaped');
    controllerCheck(!str_contains($html,'<script>window.pwned') && !str_contains($html,'<img src="https://tracking'), 'No executable mail HTML or remote images');
    $_GET=['id'=>'1','attachment'=>'0']; controllerCheck($controller->attachment() === "binary\0\xff", 'Exact downloadable bytes');
    foreach ([['id'=>[]],['id'=>'2'],['id'=>'1','attachment'=>'-1'],['id'=>'1','attachment'=>[]],['id'=>'1','attachment'=>'99']] as $query) {
        $_GET=$query; $controller->attachment(); controllerCheck(http_response_code()===404,'Missing attachment must be 404');
    }
    // GM-5: a superadmin without sysadmin role only sees mails of the working tenant (list, entry, attachment).
    $context=static function(?int $tenant): void { $c=new ReflectionClass(App\Tenancy\TenantRequestContext::class); $c->setStaticPropertyValue('memo',$tenant===null?null:['tenant'=>$tenant,'name'=>'T','legacy_owner'=>$tenant===1,'areas'=>[]]); $c->setStaticPropertyValue('resolved',true); };
    $pdo->exec("INSERT INTO mail_logs(id,log_key,tenant_id,status) VALUES(2,'k2',1,'sent'),(3,'k3',NULL,'sent')");
    $ids=static fn(?int $only): array => array_map('intval',array_column((new App\Services\MailLogService())->pageData($pdo,[],$only)['rows'],'id'));
    controllerCheck($ids(null)===[3,2,1] && $ids(1)===[2] && $ids(2)===[1] && $ids(0)===[], 'Tenant restriction of the list');
    $_SESSION['user_id']=8; $context(1); $_GET=['id'=>'1'];
    $controller->show(); controllerCheck(http_response_code()===404, 'Superadmin must not open a mail of another tenant');
    $_GET=['id'=>'1','attachment'=>'0']; $controller->attachment(); controllerCheck(http_response_code()===404, 'Superadmin must not download an attachment of another tenant');
    $context(2); $_GET=['id'=>'1']; controllerCheck(str_contains($controller->show(),'bcc@example.test'), 'Superadmin sees mails of the working tenant');
    $context(null); $_GET=['id'=>'1']; $controller->show(); controllerCheck(http_response_code()===404, 'Superadmin without working tenant sees nothing');
    $_SESSION['user_id']=7; $context(1); $_GET=['id'=>'1']; controllerCheck(str_contains($controller->show(),'bcc@example.test'), 'Sysadmin sees all tenants');
    $pdo->exec("UPDATE mail_logs SET log_key='../../.env'"); $_GET=['id'=>'1'];
    controllerCheck(!str_contains($controller->show(),'DB_PASSWORD') && http_response_code()===404,'No arbitrary file read');
    $html=(new App\Views\ViewRenderer())->render('system/mail-log',['error'=>'Migration 365 prüfen.']);
    controllerCheck(str_contains($html,'Migration 365 prüfen.') && !str_contains($html,'<table'),'Unavailable index must not appear empty');
    echo "Mail log controller: login, role gates, routes, escaping, attachment bytes, traversal and tenant restriction for superadmins passed.\n";
}
