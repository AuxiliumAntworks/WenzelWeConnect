<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $admin = false;
        public static function isSuperadmin(): bool { return self::$admin; }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    $_ENV['OPENAI_ADMIN_API_KEY'] = '';
    $_ENV['OPENAI_CREDIT_START_DATE'] = '';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) { throw new DomainException('login'); } }
    function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'fixture') { throw new DomainException('csrf'); } }
    function page_start(...$args): void {}
    function page_end(): void {}
    $controller = new \App\Http\Controller\AiSettingsController();
    try { $controller->index(); throw new LogicException('Login guard missing'); }
    catch (DomainException $e) { if ($e->getMessage() !== 'login') throw $e; }
    $GLOBALS['loggedIn'] = true;
    if (!str_contains($controller->index(),'Superadmins') || http_response_code() !== 403) throw new RuntimeException('Role guard missing');
    \App\Auth\Auth::$admin = true;
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = [];
    try { $controller->index(); throw new LogicException('CSRF guard missing'); }
    catch (DomainException $e) { if ($e->getMessage() !== 'csrf') throw $e; }
    $_POST = ['_csrf'=>'fixture','api_key'=>'never-render-this-secret','model'=>'gpt-4.1-mini'];
    $html = $controller->index();
    if (str_contains($html, 'never-render-this-secret')) throw new RuntimeException('Failed POST leaked secret');
    if (!str_contains($html, 'Guthaben derzeit nicht verfügbar')) throw new RuntimeException('Missing credit configuration must not fail the page');
    $pdo = new \PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE offer_settings (setting_key TEXT, setting_value TEXT, is_active INT)');
    $pdo->prepare('INSERT INTO offer_settings VALUES (?, ?, 1)')->execute([\App\Services\AiSettingsService::SETTING, '{"version":2,"secret":"never-render-this-secret']);
    (new \ReflectionProperty(\App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_POST = [];
    $html = $controller->index();
    if (!str_contains($html, 'abgeschnitten') || str_contains($html, 'never-render-this-secret')) throw new RuntimeException('Damaged configuration needs a safe actionable error');
    echo "AI settings controller login, role, CSRF and failed POST redaction passed.\n";
}
