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

$now = new DateTimeImmutable('2026-07-20 12:00:00');
$accountFailures = 0;
$expectedLocks = [8=>30, 9=>60, 10=>120, 11=>240, 12=>480, 13=>900, 16=>900];
for ($attempt = 1; $attempt <= 16; $attempt++) {
    // Der Session-Zähler wird wie bei einem erneuten Passwort-Login nach jeweils
    // acht Versuchen zurückgesetzt; der Kontozähler läuft bewusst weiter.
    $sessionAttempts = TwoFactorSessionThrottle::nextAttempt(($attempt - 1) % TwoFactorSessionThrottle::ATTEMPT_LIMIT);
    $state = TwoFactorSessionThrottle::nextAccountFailureState($accountFailures, $now);
    $accountFailures = $state['two_factor_failed_count'];
    assertTrue($sessionAttempts >= 1, 'Der simulierte Re-Login muss eine neue Session-Serie beginnen.');
    if (isset($expectedLocks[$attempt])) {
        assertTrue($state['lock_seconds'] === $expectedLocks[$attempt], 'Der kontogebundene Backoff muss über Re-Logins hinweg kumulieren.');
    }
}
assertTrue(TwoFactorSessionThrottle::isAccountLocked([
    'two_factor_locked_until'=>$state['two_factor_locked_until'],
], $now), 'Die kumulierte Kontosperre muss aktiv sein.');

$bootstrap = (string)file_get_contents(__DIR__ . '/../public/admin/_direct_bootstrap.php');
$twoFactorPage = (string)file_get_contents(__DIR__ . '/../public/admin/2fa/index.php');
$loginPages = [
    (string)file_get_contents(__DIR__ . '/../public/admin/login/index.php'),
    (string)file_get_contents(__DIR__ . '/../public/admin/login/password/index.php'),
];
$browserTestAccess = (string)file_get_contents(__DIR__ . '/../public/admin/browser-test-access/index.php');

assertTrue(str_contains($bootstrap, "unset(\$_SESSION['pre_2fa_user_id'], \$_SESSION['2fa_attempts'])"), 'Das Leeren der 2FA-Sitzung muss ID und Zähler entfernen.');
assertTrue(str_contains($twoFactorPage, 'direct_record_two_factor_failure()'), 'Ungültige TOTP-Codes müssen den Zähler erhöhen.');
assertTrue(str_contains($bootstrap, 'SELECT two_factor_failed_count FROM users WHERE id=:id LIMIT 1 FOR UPDATE'), 'Der Kontozähler muss mit einer Zeilensperre aktualisiert werden.');
assertTrue(str_contains($twoFactorPage, 'TwoFactorSessionThrottle::isAccountLocked($user)'), 'Eine bestehende Kontosperre muss vor der TOTP-Prüfung greifen.');
assertTrue(str_contains($twoFactorPage, 'direct_reset_two_factor_failures((int)$user[\'id\']);'), 'Nur ein gültiger 2FA-Schritt darf den Kontozähler zurücksetzen.');
assertTrue(str_contains($twoFactorPage, 'direct_clear_two_factor();') && str_contains($twoFactorPage, 'two_factor_locked=1'), 'Beim Schwellwert muss die 2FA-Sitzung verworfen und zum Passwortlogin umgeleitet werden.');
foreach ($loginPages as $loginPage) {
    assertTrue(!str_contains($loginPage, 'direct_begin_two_factor('), 'Neue Logins dürfen keine zusätzliche TOTP-Sitzung beginnen.');
    assertTrue(str_contains($loginPage, 'direct_finalize_login($user)'), 'Jeder Login muss die verpflichtende Geräteprüfung durchlaufen.');
}
assertTrue(str_contains($browserTestAccess, "\$_SESSION['2fa_attempts']"), 'Auch der Browser-Testzugang muss einen eventuell verbliebenen 2FA-Zähler entfernen.');

echo "two_factor_rate_limit_test: OK\n";
