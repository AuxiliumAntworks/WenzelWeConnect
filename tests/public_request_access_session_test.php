<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Http/CustomerAccessSession.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    'function store',
    'function code',
    'function clear',
    "'expires_at'=>time() + 7200",
    '$accessCodeInput = $hasExplicitAccessCode ? $explicitAccessCode : \\App\\Http\\CustomerAccessSession::code($_SESSION);',
    '\\App\\Http\\CustomerAccessSession::store($_SESSION, (string)$accessContext[\'code\'])',
    '\\App\\Http\\CustomerAccessSession::clear($_SESSION);',
    '?reset_customer=1',
    'Zuordnung lösen',
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Session-Zuordnung des öffentlichen Kundencodes fehlt: '.$needle);
    }
}

echo "public request access session test passed\n";
