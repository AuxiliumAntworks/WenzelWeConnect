<?php
// Secure default even if bootstrap/environment loading itself fails. APP_DEBUG
// is applied explicitly once Env is available below.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

// Early technical error capture also covers autoload/environment bootstrap failures.
require_once __DIR__ . '/../app/Core/ServerErrorMonitor.php';
\App\Core\ServerErrorMonitor::register(dirname(__DIR__));

use App\Core\Env;
use App\Core\ErrorDisplay;
use App\Core\SecurityHeaders;
use App\Admin\Layout;
use App\Http\Router;

require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/Helpers/admin.php';
Env::load(__DIR__ . '/../.env');
\App\Tenancy\TenantDomain::enforceWorkspaceLock($_SERVER, \App\Core\Database::optionalPdo());
ErrorDisplay::configureFromEnvironment();
SecurityHeaders::send();

// Einheitliche Anwendungszeitzone: sämtliche lokalen Geschäftszeiten werden
// unabhängig von PHP-FPM-, CLI- oder Hosting-Standardeinstellungen in Wien geführt.
$appTimezone = trim((string)Env::get('APP_TIMEZONE', 'Europe/Vienna')) ?: 'Europe/Vienna';
try {
    new DateTimeZone($appTimezone);
} catch (Throwable) {
    $appTimezone = 'Europe/Vienna';
}
date_default_timezone_set($appTimezone);
if (!defined('WENZEL_APP_TIMEZONE')) {
    define('WENZEL_APP_TIMEZONE', $appTimezone);
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
$__wenzel_request_started = microtime(true);
verify_csrf();

// WENZEL_BUILD:v1414_hmrc_uk_vat_checks
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// v1433: Admin-Routen werden intern ohne abschließenden Slash verarbeitet.
// Dadurch funktionieren z. B. /system/offers/pdf/?id=41 und /system/offers/pdf?id=41 identisch.
if ($path !== '/') { $path = rtrim($path, '/'); }
if (in_array($path, ['/index.php', '/public/index.php'], true)) {
    $path = '/';
} elseif (in_array($path, ['/system/index.php', '/public/admin/index.php'], true)) {
    $path = '/system';
}

// v1228: eindeutiger Deploy-/Build-Marker fuer Fehleranalyse auf Plesk/fcgid.
if (!defined('WENZEL_BUILD_ID')) {
    define('WENZEL_BUILD_ID', 'v1447_admin_csrf_session_recovery');
}
if (!headers_sent()) {
    header('X-Wenzel-Build: ' . WENZEL_BUILD_ID);
}

if (!function_exists('wenzel_render_static_500_page')) {
    function wenzel_render_static_500_page(): void
    {
        $candidates = [
            dirname(__DIR__, 2) . '/_error/500.html',
            dirname(__DIR__, 2) . '/_error/internal_server_error.html',
            dirname(__DIR__) . '/_error/500.html',
            dirname(__DIR__, 2) . '/error_docs/500.html',
            dirname(__DIR__, 2) . '/error_docs/internal_server_error.html',
            dirname(__DIR__) . '/error_docs/500.html',
            __DIR__ . '/errors/500.html',
        ];
        foreach ($candidates as $file) {
            if (is_file($file)) {
                readfile($file);
                return;
            }
        }
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fehler 500</title></head><body><h1>Fehler 500</h1><p>Diese Seite konnte nicht geladen werden.</p></body></html>';
    }
}

// SEO-Schutz für die geschlossene Angebotsanwendung. Standardmäßig aktiv.
$seoNoindexNofollow = true;
try {
    $seoSettings = Layout::settings();
    $seoNoindexNofollow = (($seoSettings['seo_noindex_nofollow'] ?? '1') === '1');
} catch (Throwable) {
    $seoNoindexNofollow = true;
}
if ($seoNoindexNofollow) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
}
// Filterzustände müssen vor dem Phase-3-Router verarbeitet werden. Gematchte
// Controller-Routen beenden die Anfrage direkt und würden die weiter unten
// stehende Legacy-Verarbeitung sonst nicht mehr erreichen.
\App\Http\AdminFilterMiddleware::handle($path);

// v399: Audit sofort am Request-Beginn starten.
// Wichtig: Der Vorher-Stand muss VOR der eigentlichen Speicherlogik gelesen werden.
// Die finale Vorher/Nachher-Protokollierung erfolgt danach automatisch im Shutdown-Hook von Audit.
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_SESSION['user_id'])) {
        \App\Core\Audit::request((int)$_SESSION['user_id']);
    }
} catch (Throwable $e) { error_log('Audit start failed: '.$e->getMessage()); }

// Deklarative Routen sind der einzige fachliche HTTP-Einstieg.
$phase3RoutesFile = dirname(__DIR__).'/app/Http/routes.php';
if (is_file($phase3RoutesFile)) {
    $phase3Router = require $phase3RoutesFile;
    if ($phase3Router instanceof Router && $phase3Router->dispatch((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path)) {
        exit;
    }
}

http_response_code(404); view_header('Nicht gefunden'); echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Seite nicht gefunden.</div><a href="/system">Zum Admin-Bereich</a></main>'; view_footer();
