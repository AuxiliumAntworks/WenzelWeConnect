<?php
declare(strict_types=1);

// Loopback-only transport fixture. Real Auth, CSRF, Router, Controller and View;
// only session establishment and the common page frame are synthetic.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(404); exit;
}
$db = getenv('WECONNECT_FREIGHT_NOTICE_TEST_DB');
if (!is_string($db) || !is_file($db) || is_link($db) || is_link(dirname($db))
    || fileowner($db) !== posix_geteuid()
    || !str_starts_with(basename(dirname($db)), 'weconnect-freight-notice-')
    || realpath(dirname(dirname($db))) !== '/private/tmp') {
    throw new RuntimeException('Isolated synthetic SQLite fixture required');
}
$root = dirname(__DIR__, 2);
spl_autoload_register(static function (string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});
// Deliberately no .env or production bootstrap/database connection.
$pdo = new PDO('sqlite:'.$db, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA query_only=ON');
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$_ENV['TENANT_WORKSPACE_UI'] = '0';
session_save_path(dirname($db));
session_name('FREIGHT_NOTICE_SYNTHETIC');
session_start();
require $root.'/app/Helpers/helpers.php';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/fixture/session') {
    $actor = (int)($_GET['actor'] ?? 1);
    if (!in_array($actor, [0,1,2,3,4,5], true)) { http_response_code(400); exit; }
    $_SESSION = ['user_id'=>$actor, '2fa_passed'=>($_GET['mfa'] ?? '1') === '1', 'device_credential_id'=>10+$actor];
    if (isset($_GET['view'])) $_SESSION['superadmin_view_role_id'] = 3;
    header('Content-Type: application/json');
    echo json_encode(['csrf'=>csrf_token()]);
    return;
}
function csrf_check(): void { App\Security\Csrf::verifyRequest(); }
function page_start(string $title, string $subtitle='', mixed $badge=null, string $kicker=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>'.e($title).'</title></head><body><main><header><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></header>';
}
function page_end(): void { echo '</main></body></html>'; }
$router = require $root.'/app/Http/routes.php';
if (!$router->dispatch($_SERVER['REQUEST_METHOD'], $path)) {
    http_response_code(404); echo 'Test route missing';
}
