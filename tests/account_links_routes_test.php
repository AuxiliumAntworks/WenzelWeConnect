<?php
declare(strict_types=1);

// Verknüpfte Mandantenkonten (Nutzerauftrag 09.11.2026): Routen, Zugriffsregeln, Ansicht und Assetversion.
// routes.php liest beim Laden eine Betriebsfreigabe; der lokale Lesemodus vermeidet dafür eine Datenbank.
putenv('APP_ENV=local');
putenv('TENANT_OFFER_READS=1');
require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Http\Controller\AccountLinkController;
use App\Http\Router;

$fail = static function (string $message): never { fwrite(STDERR, $message."\n"); exit(1); };
$router = require dirname(__DIR__).'/app/Http/routes.php';
$routesProperty = new ReflectionProperty(Router::class, 'routes');
$routes = $routesProperty->getValue($router);

$expected = [
    ['POST', '/system/account-links/start', 'start', Router::LOGIN],
    ['GET', '/system/account-links/confirm', 'confirm', Router::LOGIN],
    ['POST', '/system/account-links/confirm', 'confirm', Router::LOGIN],
    ['POST', '/system/account-links/unlink', 'unlink', Router::LOGIN],
    ['GET', '/system/account-links/open', 'open', Router::PUBLIC],
];
foreach ($expected as [$method, $path, $action, $access]) {
    $route = $routes[$method][$path] ?? null;
    if (!is_array($route)) { $fail($method.' '.$path.' fehlt'); }
    if (($route['handler'] ?? null) !== [AccountLinkController::class, $action]) { $fail($method.' '.$path.' falscher Handler'); }
    if (($route['access'] ?? null) !== $access) { $fail($method.' '.$path.' falsche Zugriffsregel'); }
}
foreach (['GET /system/account-links/start', 'GET /system/account-links/unlink', 'POST /system/account-links/open'] as $absent) {
    [$method, $path] = explode(' ', $absent);
    if (isset($routes[$method][$path])) { $fail($absent.' darf nicht existieren'); }
}

// Kein Klartext-Code im Profil, CSRF in allen Formularen, Bestätigung nur per POST.
$root = dirname(__DIR__);
$profile = (string)file_get_contents($root.'/app/Views/users/account-links.php');
$confirm = (string)file_get_contents($root.'/app/Views/users/account-link-confirm.php');
foreach (['account-links.php' => $profile, 'account-link-confirm.php' => $confirm] as $name => $source) {
    if (substr_count($source, '<form method="post"') !== substr_count($source, 'csrf_field()')) { $fail($name.': jedes POST-Formular braucht csrf_field()'); }
}
if (!str_contains($confirm, 'action="/system/account-links/confirm"')) { $fail('Bestätigung muss per POST erfolgen'); }

// Header: Wechselziel nur über benanntes Mandantenfenster; Assets mit Inhaltsversion.
$switch = (string)file_get_contents($root.'/app/Views/tenancy/workspace-switch.php');
if (!str_contains($switch, 'data-account-link-jump') || !str_contains($switch, '$link[' . "'window']")) { $fail('Wechsel-Icon ohne benanntes Zielfenster'); }
if (App\Auth\AccountLinkService::windowName('weconnect.wecombi.test') !== 'wenzel-weconnect-weconnect.wecombi.test') { $fail('Fenstername je Domain'); }
// Ohne Verknüpfung bleiben die bisherigen Fensternamen unverändert (siehe wemail_surface_test).
$js = (string)file_get_contents($root.'/public/assets/admin/account-links.js');
if (!str_contains($js, "dataset.accountLinks === '1'") || !str_contains((string)file_get_contents($root.'/app/Admin/Layout.php'), 'data-account-links="1"')) { $fail('Fensternamen nur für verknüpfte Konten ändern'); }
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
foreach (['account-links.css', 'account-links.js'] as $asset) {
    if (!str_contains($layout, "'assets/admin/".$asset."'")) { $fail($asset.' ohne Inhaltsversion'); }
    if (!is_file($root.'/public/assets/admin/'.$asset)) { $fail($asset.' fehlt'); }
}
// Abmelden: verknüpfte Konten nicht im Ansichtswechsel/Impersonation.
$logout = (string)file_get_contents($root.'/app/Http/Controller/AuthenticationController.php');
if (!preg_match('/isImpersonating\(\).*isViewAsActive\(\).*logoutLinked/s', $logout)) { $fail('Abmelden verknüpfter Konten ohne Impersonationsschutz'); }

echo "account links routes test passed\n";
