<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    'function wenzel_customer_request_access_session_store',
    'function wenzel_customer_request_access_session_code',
    'function wenzel_customer_request_access_session_clear',
    "'expires_at'=>time() + 7200",
    "\$accessCodeInput = \$hasExplicitAccessCode ? \$explicitAccessCode : wenzel_customer_request_access_session_code();",
    'wenzel_customer_request_access_session_store((string)$accessContext[\'code\'])',
    'wenzel_customer_request_access_session_clear();',
    '?reset_customer=1',
    'Zuordnung lösen',
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Session-Zuordnung des öffentlichen Kundencodes fehlt: '.$needle);
    }
}

echo "public request access session test passed\n";
