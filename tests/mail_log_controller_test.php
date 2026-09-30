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
    $pdo->exec('CREATE TABLE mail_logs(id INTEGER PRIMARY KEY,log_key TEXT)');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
    $log=new App\Services\MailLogService(indexWriter:static function(array $r)use($pdo):void {
        $pdo->prepare('INSERT OR REPLACE INTO mail_logs VALUES(1,?)')->execute([$r['log_key']]);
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
    $pdo->exec("UPDATE mail_logs SET log_key='../../.env'"); $_GET=['id'=>'1'];
    controllerCheck(!str_contains($controller->show(),'DB_PASSWORD') && http_response_code()===404,'No arbitrary file read');
    $html=(new App\Views\ViewRenderer())->render('system/mail-log',['error'=>'Migration 365 prüfen.']);
    controllerCheck(str_contains($html,'Migration 365 prüfen.') && !str_contains($html,'<table'),'Unavailable index must not appear empty');
    echo "Mail log controller: login, role gates, routes, escaping, attachment bytes and traversal passed.\n";
}
