<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Auth\TwoFactorSessionThrottle;

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$attempts = 0;
for ($i = 1; $i <= TwoFactorSessionThrottle::ATTEMPT_LIMIT; $i++) {
    $attempts = TwoFactorSessionThrottle::nextAttempt($attempts);
    assertTrue($attempts === $i, 'Der Fehlversuchszähler muss genau einmal pro Versuch steigen.');
    assertTrue(
        TwoFactorSessionThrottle::isExhausted($attempts) === ($i === TwoFactorSessionThrottle::ATTEMPT_LIMIT),
        'Die 2FA-Sitzung darf erst beim konfigurierten Schwellwert gesperrt werden.'
    );
}
assertTrue(
    TwoFactorSessionThrottle::nextAttempt($attempts) === TwoFactorSessionThrottle::ATTEMPT_LIMIT,
    'Der Zähler muss am Schwellwert gedeckelt bleiben.'
);

$bootstrap = (string)file_get_contents(__DIR__ . '/../public/admin/_direct_bootstrap.php');
$twoFactorPage = (string)file_get_contents(__DIR__ . '/../public/admin/2fa/index.php');
$loginPages = [
    (string)file_get_contents(__DIR__ . '/../public/admin/login/index.php'),
    (string)file_get_contents(__DIR__ . '/../public/admin/login/password/index.php'),
];
$browserTestAccess = (string)file_get_contents(__DIR__ . '/../public/admin/browser-test-access/index.php');

assertTrue(str_contains($bootstrap, "unset(\$_SESSION['pre_2fa_user_id'], \$_SESSION['2fa_attempts'])"), 'Das Leeren der 2FA-Sitzung muss ID und Zähler entfernen.');
assertTrue(str_contains($twoFactorPage, 'direct_record_two_factor_failure()'), 'Ungültige TOTP-Codes müssen den Zähler erhöhen.');
assertTrue(str_contains($twoFactorPage, 'direct_clear_two_factor();') && str_contains($twoFactorPage, 'two_factor_locked=1'), 'Beim Schwellwert muss die 2FA-Sitzung verworfen und zum Passwortlogin umgeleitet werden.');
foreach ($loginPages as $loginPage) {
    assertTrue(str_contains($loginPage, 'direct_begin_two_factor((int)$user[\'id\']);'), 'Jeder Passwortlogin muss eine neue, zurückgesetzte 2FA-Sitzung beginnen.');
}
assertTrue(str_contains($browserTestAccess, "\$_SESSION['2fa_attempts']"), 'Auch der Browser-Testzugang muss einen eventuell verbliebenen 2FA-Zähler entfernen.');

echo "two_factor_rate_limit_test: OK\n";
