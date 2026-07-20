<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Auth/PasswordLoginThrottle.php';

use App\Auth\PasswordLoginThrottle;

$source = file_get_contents(dirname(__DIR__).'/public/admin/_direct_bootstrap.php');
if ($source === false) {
    fwrite(STDERR, "direct login source could not be read\n");
    exit(1);
}
$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};

$start = strpos($source, 'function direct_password_login_user(');
$end = strpos($source, 'function direct_password_login_failure_delay(', $start ?: 0);
$login = ($start === false || $end === false) ? '' : substr($source, $start, $end - $start);
foreach ([
    '$pdo->beginTransaction()',
    'SELECT * FROM users WHERE id=:id LIMIT 1 FOR UPDATE',
    'PasswordLoginThrottle::nextFailureState',
    'UPDATE users SET failed_login_count=:failed_count,locked_until=:locked_until,failed_login_network_key=:network_key',
    '$pdo->commit()',
    '$pdo->inTransaction()',
    '$pdo->rollBack()',
] as $required) {
    if (!str_contains($login, $required)) { $fail('atomic login throttle step missing: '.$required); }
}

$begin = strpos($login, '$pdo->beginTransaction()');
$lock = strpos($login, 'FOR UPDATE');
$state = strpos($login, 'PasswordLoginThrottle::nextFailureState');
$update = strpos($login, 'UPDATE users SET failed_login_count');
$commit = strpos($login, '$pdo->commit()', $update ?: 0);
$audit = strpos($login, "Audit::log('login.password_failed'");
$delay = strrpos($login, 'direct_password_login_failure_delay()');
if (!($begin < $lock && $lock < $state && $state < $update && $update < $commit && $commit < $audit && $commit < $delay)) {
    $fail('row lock, update, commit, audit and delay ordering is unsafe');
}

// Simuliert N serialisierte Teilnehmer nach Erwerb derselben FOR-UPDATE-Zeilensperre.
$failures = 0;
$networkKey = PasswordLoginThrottle::networkKey('198.51.100.10');
$parallelAttempts = 4;
for ($attempt = 0; $attempt < $parallelAttempts; $attempt++) {
    $next = PasswordLoginThrottle::nextFailureState($failures, new DateTimeImmutable('2026-07-19 12:00:00'), $networkKey, $networkKey);
    $failures = $next['failed_login_count'];
}
if ($failures !== $parallelAttempts) {
    $fail('serialized failure states did not preserve every attempt');
}

fwrite(STDOUT, "password login race test passed\n");
