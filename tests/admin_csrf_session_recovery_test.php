<?php
declare(strict_types=1);

$case = (string)($argv[1] ?? '');
if ($case !== '') {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = $case === 'expired_public'
        ? '/anfrage'
        : '/system/offers/block-edit/?offer_id=202&id=2839';
    $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
    $_POST = ['_csrf' => 'form-token'];
    $_SESSION = [];

    if ($case === 'valid_admin') {
        $_SESSION = ['user_id' => 17, '_csrf' => 'form-token'];
    } elseif ($case === 'invalid_admin') {
        $_SESSION = ['user_id' => 17, '_csrf' => 'new-session-token'];
    }

    require dirname(__DIR__).'/app/Helpers/helpers.php';
    verify_csrf();
    echo "continued\n";
    exit(0);
}

$run = static function (string $name): array {
    $command = [PHP_BINARY, __FILE__, $name];
    $pipes = [];
    $process = proc_open($command, [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('CSRF subprocess could not be started');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    return [$exitCode, (string)$stdout, (string)$stderr];
};

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

[$validCode, $validOutput, $validError] = $run('valid_admin');
$assert($validCode === 0 && trim($validOutput) === 'continued' && $validError === '', 'valid admin CSRF token was rejected');

[$expiredCode, $expiredOutput, $expiredError] = $run('expired_admin');
$assert($expiredCode === 0 && trim($expiredOutput) === 'continued' && $expiredError === '', 'expired admin session does not reach the login guard');

[$invalidCode, $invalidOutput] = $run('invalid_admin');
$assert($invalidCode === 0 && str_contains($invalidOutput, 'Formularsitzung ist nicht mehr gültig'), 'active admin session accepts a mismatching token');

[$publicCode, $publicOutput] = $run('expired_public');
$assert($publicCode === 0 && str_contains($publicOutput, 'Formularsitzung ist nicht mehr gültig'), 'public POST incorrectly receives the admin session recovery exception');

echo "admin csrf session recovery test passed\n";
