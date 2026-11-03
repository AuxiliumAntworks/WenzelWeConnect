<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
require dirname(__DIR__, 2).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__, 2).'/.env');
\App\Tenancy\TenantDomain::enforceWorkspaceLock($_SERVER, \App\Core\Database::optionalPdo());
\App\Core\SecurityHeaders::send();
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$routeSurface = 'signature-contact';
$router = require dirname(__DIR__, 2).'/app/Http/routes.php';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!$router->dispatch($method, \App\Http\SignatureContactRequest::path($_SERVER))) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Methode nicht erlaubt.';
}
