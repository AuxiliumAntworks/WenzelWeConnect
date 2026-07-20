<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Auth/PasswordLoginThrottle.php';

use App\Auth\PasswordLoginThrottle;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};
$now = new DateTimeImmutable('2026-07-18 12:00:00');
$expectedSeconds = [1=>0, 2=>0, 3=>0, 4=>0, 5=>30, 6=>60, 7=>120, 8=>240, 9=>480, 10=>900, 20=>900];
foreach ($expectedSeconds as $attempts => $seconds) {
    if (PasswordLoginThrottle::lockSecondsForFailures($attempts) !== $seconds) {
        $fail('unexpected lock duration after '.$attempts.' failures');
    }
}

$state = ['failed_login_count'=>0, 'locked_until'=>null, 'lock_seconds'=>0];
for ($attempt = 1; $attempt <= 10; $attempt++) {
    $state = PasswordLoginThrottle::nextFailureState($state['failed_login_count'], $now);
}
if ($state['failed_login_count'] !== 10 || $state['lock_seconds'] !== 900 || $state['locked_until'] !== '2026-07-18 12:15:00') {
    $fail('ten failed attempts must result in a capped temporary lock');
}
$attackerNetwork = PasswordLoginThrottle::networkKey('198.51.100.42');
$sameNetwork = PasswordLoginThrottle::networkKey('198.51.100.99');
$victimNetwork = PasswordLoginThrottle::networkKey('203.0.113.8');
if ($attackerNetwork === null || $attackerNetwork !== $sameNetwork || $attackerNetwork === $victimNetwork) {
    $fail('IPv4 network keys must group only addresses in the same /24');
}
$state['failed_login_network_key'] = $attackerNetwork;
if (!PasswordLoginThrottle::isLocked($state, $attackerNetwork, $now)) {
    $fail('future locked_until must block authentication');
}
if (PasswordLoginThrottle::isLocked($state, $victimNetwork, $now)) {
    $fail('a lock caused by another network must not lock out the legitimate network');
}
if (PasswordLoginThrottle::isLocked($state, $attackerNetwork, $now->modify('+16 minutes'))) {
    $fail('temporary lock must expire automatically');
}

// Ein einzelner Versuch aus einem anderen Netz darf eine bestehende Serie
// nicht fortsetzen und damit keine fremde Kontosperre aufrechterhalten.
$targeted = PasswordLoginThrottle::nextFailureState(10, $now, $victimNetwork, $attackerNetwork);
if ($targeted['failed_login_count'] !== 1 || $targeted['lock_seconds'] !== 0 || $targeted['locked_until'] !== null) {
    $fail('a different network must start a separate failure series');
}

$bootstrap = file_get_contents(dirname(__DIR__).'/public/admin/_direct_bootstrap.php');
$loginPage = file_get_contents(dirname(__DIR__).'/public/admin/login/index.php');
$passwordPage = file_get_contents(dirname(__DIR__).'/public/admin/login/password/index.php');
if ($bootstrap === false || $loginPage === false || $passwordPage === false) {
    $fail('login source files could not be read');
}
if (substr_count($bootstrap, 'locked_until=NULL, failed_login_network_key=NULL') < 1) {
    $fail('successful final login must clear failed count and locked_until');
}
foreach ([$loginPage, $passwordPage] as $page) {
    if (!str_contains($page, 'direct_password_login_user($login, $password)') || str_contains($page, 'password_verify(')) {
        $fail('password login routes must use only the shared throttled authentication path');
    }
}

fwrite(STDOUT, "password login throttle tests passed\n");
