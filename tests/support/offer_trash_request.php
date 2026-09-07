<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $loggedIn = true;
        public static bool $allowed = true;
        public static array $permissions = [];
        public static function requireLogin(): void { if (!self::$loggedIn) { http_response_code(401); throw new \RuntimeException('login-required'); } }
        public static function requirePermission(string $permission): void {
            self::$permissions[] = $permission;
            if (!self::$allowed) { http_response_code(403); throw new \RuntimeException('permission-required'); }
        }
    }
}
namespace App\Services {
    function redirect(string $path): never { $GLOBALS['trashRequestOutput']['redirect'] = $path; \redirect($path); }
}
namespace {
require __DIR__.'/offer_trash_bootstrap.php';
function require_login(): void { App\Auth\Auth::requireLogin(); }
function require_offers_ready(): void {}
function csrf_check(): void { verify_csrf(); }
function current_user_id(): int { return (int)($_SESSION['user_id'] ?? 0); }
function page_start(string $title, string $subtitle = ''): void { echo '<h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'; }
function page_end(): void { echo '<footer></footer>'; }
function wenzel_admin_pagination_controls(array $state): string {
    $GLOBALS['trashRequestOutput']['pagination'] = $state;
    return '<nav data-page="'.(int)$state['page'].'"></nav>';
}
// Use the actual shared pagination helper. No offer business logic or route block
// is extracted from the frontcontroller; requests dispatch the registered routes.
$front = file_get_contents(dirname(__DIR__, 2).'/public/index.php');
if (!preg_match('/function wenzel_admin_pagination_state\(.*?\n\}/s', $front, $match)) { throw new RuntimeException('Shared pagination helper missing'); }
eval($match[0]);

$request = json_decode((string)file_get_contents('php://stdin'), true, 512, JSON_THROW_ON_ERROR);
$pdo = trashFixture();
if ($request['hidden'] ?? false) { $pdo->exec("UPDATE offers SET hidden_at='2026-09-01 10:00:00',hidden_by=9,hidden_reason='Prüfung Süd' WHERE id=11"); }
if ($request['many'] ?? false) {
    $stmt = $pdo->prepare("INSERT INTO offers (id,customer_id,offer_number,status,hidden_at,hidden_by) VALUES (:id,1,:number,'draft','2026-09-01 10:00:00',7)");
    for ($id = 100; $id < 160; $id++) { $stmt->execute([':id'=>$id, ':number'=>'A-'.$id]); }
}
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->failure = $request['failure'] ?? '';
$pdo->queries = [];
App\Auth\Auth::$loggedIn = $request['logged_in'] ?? true;
App\Auth\Auth::$allowed = $request['allowed'] ?? true;
$_SESSION = ['_csrf'=>'request-token','user_id'=>7];
$_POST = $request['post'] ?? [];
$_GET = $request['get'] ?? [];
$_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'POST';
$_SERVER['REQUEST_URI'] = $request['path'];
$GLOBALS['trashRequestOutput'] = [];
ob_start();
register_shutdown_function(static function() use ($pdo): void {
    $out = $GLOBALS['trashRequestOutput'];
    $out['body'] = (string)ob_get_clean(); $out['status'] = http_response_code() ?: 200;
    $out['queries'] = $pdo->queries; $pdo->failure = '';
    $out['offer'] = trashOffer($pdo); $out['related'] = trashRelated($pdo);
    $out['audit'] = App\Core\Audit::$events; $out['permissions'] = App\Auth\Auth::$permissions;
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});
try {
    $router = require dirname(__DIR__, 2).'/app/Http/routes.php';
    $GLOBALS['trashRequestOutput']['matched'] = $router->dispatch($_SERVER['REQUEST_METHOD'], $request['path']);
} catch (Throwable $e) { $GLOBALS['trashRequestOutput']['error'] = $e->getMessage(); }
}
