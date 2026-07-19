<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if ($source === false) {
    fwrite(STDERR, "M365 login source could not be read\n");
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$completeStart = strpos($source, 'function wenzel_auth_m365_complete_login(');
$completeEnd = strpos($source, 'function wenzel_after_login_redirect_path(', $completeStart ?: 0);
$complete = ($completeStart === false || $completeEnd === false) ? '' : substr($source, $completeStart, $completeEnd - $completeStart);
foreach ([
    "\$user['two_factor_enabled']",
    "\$_SESSION['pre_2fa_user_id'] = \$userId",
    "\$_SESSION['2fa_attempts'] = 0",
    "unset(\n            \$_SESSION['user_id']",
    "redirect('/admin/2fa/')",
    'wenzel_device_pairing_required_redirect($user)',
] as $required) {
    if (!str_contains($complete, $required)) { $fail('M365 2FA enforcement missing: '.$required); }
}

$twoFactorCheck = strpos($complete, '$twoFactorEnabled');
$twoFactorRedirect = strpos($complete, "redirect('/admin/2fa/')");
$deviceCheck = strpos($complete, 'wenzel_device_pairing_required_redirect($user)');
$sessionGrant = strpos($complete, "\$_SESSION['user_id'] = \$userId");
if (!($twoFactorCheck < $twoFactorRedirect && $twoFactorRedirect < $deviceCheck && $deviceCheck < $sessionGrant)) {
    $fail('M365 login must enforce TOTP before device checks and session grant');
}

$callbackStart = strpos($source, "if (\$path === '/admin/login/microsoft/callback')");
$callbackEnd = strpos($source, "if (\$path === '/admin/2fa')", $callbackStart ?: 0);
$callback = ($callbackStart === false || $callbackEnd === false) ? '' : substr($source, $callbackStart, $callbackEnd - $callbackStart);
if (!str_contains($callback, 'wenzel_auth_m365_complete_login($user, $email, $me)')) {
    $fail('M365 callback does not use the protected completion function');
}
if (str_contains($callback, 'wenzel_device_pairing_required_redirect($user)')) {
    $fail('M365 callback still bypasses TOTP by running device flow first');
}

$direct = (string)file_get_contents(dirname(__DIR__).'/public/admin/_direct_bootstrap.php');
$twoFactorPage = (string)file_get_contents(dirname(__DIR__).'/public/admin/2fa/index.php');
if (!str_contains($twoFactorPage, 'direct_finalize_login($user)')
    || !str_contains($direct, 'function direct_finalize_login(array $user)')) {
    $fail('TOTP success no longer continues through the shared device/login finalizer');
}

fwrite(STDOUT, "M365 SSO two-factor test passed\n");
