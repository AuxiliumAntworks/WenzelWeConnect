<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static bool $admin = false; public static function isSuperadmin(): bool { return self::$admin; } }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    function require_login(): void { if (empty($GLOBALS['loggedIn'])) { throw new DomainException('login'); } }
    function page_start(...$args): void {}
    function page_end(): void {}
    $controller = new App\Http\Controller\AiRequestLogController();
    try { $controller->index(); throw new LogicException('Login guard missing'); } catch (DomainException) {}
    $GLOBALS['loggedIn'] = true;
    if (!str_contains($controller->index(),'Superadmins') || http_response_code() !== 403) throw new RuntimeException('Role guard missing');
    $router = require __DIR__.'/../app/Http/routes.php';
    $routes = (new ReflectionProperty($router,'routes'))->getValue($router);
    $route = $routes['GET']['/system/settings/ai-request-log'] ?? [];
    if (($route['access'] ?? '') !== App\Http\Router::SUPERADMIN || ($route['handler'][0] ?? '') !== App\Http\Controller\AiRequestLogController::class || isset($routes['POST']['/system/settings/ai-request-log'])) throw new RuntimeException('Read-only superadmin route missing');
    $html = (new App\Views\ViewRenderer())->render('system/ai-request-log',['error'=>'Migration 357 prüfen.']);
    if (!str_contains($html,'Migration 357 prüfen.') || str_contains($html,'<table')) throw new RuntimeException('Unavailable storage must not appear empty');
    echo "AI log controller: login, superadmin, read-only route and unavailable view passed.\n";
}
