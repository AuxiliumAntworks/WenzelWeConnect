<?php

declare(strict_types=1);

$source = (string)file_get_contents(dirname(__DIR__).'/app/Services/LoginSessionService.php');
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$complete = $source;
foreach ([
    "\$user['two_factor_enabled']",
    "\$session['pre_2fa_user_id'] = \$userId",
    "\$session['2fa_attempts'] = 0",
    "unset(\n                \$session['user_id']",
    "return '/system/2fa/'",
    'LoginSessionService::deviceRedirect($pdo, $server, $session, $user)',
] as $required) {
    if (!str_contains($complete, $required)) { $fail('M365 2FA enforcement missing: '.$required); }
}

$twoFactorCheck = strpos($complete, '$twoFactorEnabled');
$twoFactorRedirect = strpos($complete, "return '/system/2fa/'");
$deviceCheck = strpos($complete, 'LoginSessionService::deviceRedirect($pdo, $server, $session, $user)');
$sessionGrant = strpos($complete, "\$session['user_id'] = \$userId");
if (!($twoFactorCheck < $twoFactorRedirect && $twoFactorRedirect < $deviceCheck && $deviceCheck < $sessionGrant)) {
    $fail('M365 login must enforce TOTP before device checks and session grant');
}

$callback = (string)file_get_contents(dirname(__DIR__).'/app/Services/MicrosoftLoginFlowService.php');
if (!str_contains($callback, 'LoginSessionService::completeMicrosoft($pdo, $server, $session, $user, $email, $me)')) {
    $fail('M365 callback does not use the protected completion function');
}
if (str_contains($callback, 'LoginSessionService::deviceRedirect($pdo, $server, $session, $user)')) {
    $fail('M365 callback still bypasses TOTP by running device flow first');
}

$direct = (string)file_get_contents(dirname(__DIR__).'/public/admin/_direct_bootstrap.php');
$twoFactorPage = (string)file_get_contents(dirname(__DIR__).'/public/admin/2fa/index.php');
if (!str_contains($twoFactorPage, 'direct_finalize_login($user)')
    || !str_contains($direct, 'function direct_finalize_login(array $user)')) {
    $fail('TOTP success no longer continues through the shared device/login finalizer');
}

fwrite(STDOUT, "M365 SSO two-factor test passed\n");
