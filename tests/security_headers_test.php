<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Core\SecurityHeaders;

function security_headers_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$httpHeaders = SecurityHeaders::values([
    'HTTPS' => 'off',
    'SERVER_PORT' => '80',
]);

foreach ([
    'X-Frame-Options',
    'X-Content-Type-Options',
    'Referrer-Policy',
    'Permissions-Policy',
    'Content-Security-Policy-Report-Only',
    'Content-Security-Policy',
] as $requiredHeader) {
    security_headers_assert(isset($httpHeaders[$requiredHeader]), "{$requiredHeader} fehlt in der zentralen Policy");
}

security_headers_assert(!isset($httpHeaders['Strict-Transport-Security']), 'HSTS darf bei HTTP nicht gesendet werden');
security_headers_assert($httpHeaders['X-Frame-Options'] === 'SAMEORIGIN', 'Frame-Schutz muss SAMEORIGIN verwenden');
security_headers_assert($httpHeaders['X-Content-Type-Options'] === 'nosniff', 'MIME-Sniffing muss deaktiviert sein');
security_headers_assert(str_contains($httpHeaders['Permissions-Policy'], 'publickey-credentials-get=(self)'), 'WebAuthn muss für dieselbe Origin erlaubt bleiben');
security_headers_assert(str_contains($httpHeaders['Content-Security-Policy-Report-Only'], "object-src 'none'"), 'CSP muss Plugins/Objekte sperren');
security_headers_assert(str_contains($httpHeaders['Content-Security-Policy-Report-Only'], "frame-ancestors 'self'"), 'CSP muss Einbettung fremder Origins melden');
foreach (["base-uri 'self'", "object-src 'none'", "frame-ancestors 'self'", "form-action 'self'"] as $directive) {
    security_headers_assert(str_contains($httpHeaders['Content-Security-Policy'], $directive), 'Enforced CSP missing '.$directive);
}

foreach ([
    ['HTTPS' => 'on'],
    ['SERVER_PORT' => '443'],
    ['HTTP_X_FORWARDED_PROTO' => 'https, http'],
] as $httpsServer) {
    $httpsHeaders = SecurityHeaders::values($httpsServer);
    security_headers_assert(($httpsHeaders['Strict-Transport-Security'] ?? '') === 'max-age=31536000', 'HSTS fehlt bei erkanntem HTTPS');
}

$root = dirname(__DIR__);
$entryPoints = [
    $root . '/public/index.php' => 'SecurityHeaders::send();',
    $root . '/public/admin/_direct_bootstrap.php' => 'SecurityHeaders::send();',
    $root . '/app/Admin/Layout.php' => 'SecurityHeaders::send();',
];
foreach ($entryPoints as $file => $needle) {
    $source = (string)file_get_contents($file);
    security_headers_assert(str_contains($source, $needle), basename($file) . ' bindet die zentrale Header-Policy nicht ein');
}

foreach ([$root . '/.htaccess', $root . '/public/.htaccess'] as $config) {
    $source = (string)file_get_contents($config);
    security_headers_assert(str_contains($source, 'Content-Security-Policy-Report-Only'), basename(dirname($config)) . '/.htaccess deckt statische Dateien nicht ab');
    security_headers_assert(str_contains($source, 'Header always set Content-Security-Policy "'), 'Enforced static CSP missing');
    security_headers_assert(str_contains($source, 'X-Content-Type-Options'), basename(dirname($config)) . '/.htaccess setzt nosniff nicht');
}

echo "OK: Zentrale Security-Header, HTTPS-Erkennung und statische Asset-Abdeckung sind abgesichert.\n";
