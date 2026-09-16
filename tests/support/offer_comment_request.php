<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $loggedIn=true;
        public static bool $allowed=true;
        public static function requireLogin(): void { if(!self::$loggedIn){http_response_code(401);throw new \RuntimeException('login-required');} }
        public static function requirePermission(string $permission): void { if(!self::$allowed){http_response_code(403);throw new \RuntimeException('permission-required');} }
    }
}
namespace App\Services {
    function redirect(string $path): never { $GLOBALS['commentRequestOutput']['redirect']=$path; \redirect($path); }
    function csrf_check(): void { \verify_csrf(); }
}
namespace {
require __DIR__.'/offer_comment_bootstrap.php';
function require_login(): void { App\Auth\Auth::requireLogin(); }
require_once __DIR__.'/offer_module_access_stub.php';
function require_offers_ready(): void {}

$request=json_decode((string)file_get_contents('php://stdin'),true,512,JSON_THROW_ON_ERROR);
$pdo=commentFixture();
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->failure=$request['failure'] ?? '';
App\Auth\Auth::$loggedIn=$request['logged_in'] ?? true;
App\Auth\Auth::$allowed=$request['allowed'] ?? true;
$GLOBALS['commentTestActor']=7;
$_SESSION=['_csrf'=>'request-token','user_id'=>7];
$_POST=$request['post'] ?? [];
$_SERVER['REQUEST_METHOD']=$request['method'] ?? 'POST';
$_SERVER['REQUEST_URI']=$request['path'];
$_SERVER['HTTP_HOST']='example.test';
$_SERVER['HTTPS']='on';
$GLOBALS['commentRequestOutput']=[];
ob_start();
register_shutdown_function(static function() use($pdo): void {
    $out=$GLOBALS['commentRequestOutput'];$out['body']=(string)ob_get_clean();$out['status']=http_response_code() ?: 200;
    $pdo->failure='';
    $out['leads']=$pdo->query('SELECT * FROM leads ORDER BY id')->fetchAll();
    $out['entries']=$pdo->query('SELECT * FROM lead_entries ORDER BY id')->fetchAll();
    $hasNotes=(bool)$pdo->query("SELECT name FROM sqlite_master WHERE name='offer_notes'")->fetchColumn();
    $out['notes']=$hasNotes?$pdo->query('SELECT * FROM offer_notes ORDER BY id')->fetchAll():[];
    $out['audit']=App\Core\Audit::$events;
    $out['schema_calls']=$pdo->schemaCalls;
    echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
});
try {
    $router=require dirname(__DIR__,2).'/app/Http/routes.php';
    $GLOBALS['commentRequestOutput']['matched']=$router->dispatch($_SERVER['REQUEST_METHOD'], $request['path']);
} catch(Throwable $e) { $GLOBALS['commentRequestOutput']['error']=$e->getMessage(); }
}
