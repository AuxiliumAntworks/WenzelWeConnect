<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

use App\Core\ErrorDisplay;

$fail = static function (string $message): never {
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
};

foreach (['false', '0', 'off', 'no', '', 'invalid-value', null] as $value) {
    if (ErrorDisplay::configure($value) !== false || ini_get('display_errors') !== '0') {
        $fail('APP_DEBUG muss für unsichere oder falsche Werte deaktiviert bleiben');
    }
}

foreach (['true', '1', 'on', 'yes', true] as $value) {
    if (ErrorDisplay::configure($value) !== true || ini_get('display_errors') !== '1') {
        $fail('APP_DEBUG=true muss die Fehleranzeige aktivieren');
    }
}

$root = dirname(__DIR__);
$php = PHP_BINARY;
$bootstrap = var_export($root . '/app/bootstrap.php', true);
$class = var_export(ErrorDisplay::class, true);
$runProbe = static function (string $debugValue) use ($php, $bootstrap, $class): array {
    $code = 'require ' . $bootstrap . '; '
        . $class . '::configure(' . var_export($debugValue, true) . '); '
        . 'ini_set("log_errors", "0"); trigger_error("TASK023_SIMULATED_ERROR", E_USER_WARNING); echo "RESPONSE_END";';
    $descriptors = [
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open([$php, '-r', $code], $descriptors, $pipes);
    if (!is_resource($process)) {
        return ['', '', 1];
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    return [(string)$stdout, (string)$stderr, $exit];
};

[$productionResponse] = $runProbe('false');
if (str_contains($productionResponse, 'TASK023_SIMULATED_ERROR')) {
    $fail('APP_DEBUG=false gibt simulierte PHP-Fehler im Response aus');
}
if (!str_contains($productionResponse, 'RESPONSE_END')) {
    $fail('Produktionsprobe wurde nicht vollständig ausgeführt');
}

[$debugResponse, $debugErrors] = $runProbe('true');
if (!str_contains($debugResponse . $debugErrors, 'TASK023_SIMULATED_ERROR')) {
    $fail('APP_DEBUG=true zeigt den simulierten Fehler nicht an');
}

$frontController = (string)file_get_contents($root . '/public/index.php');
$directBootstrap = (string)file_get_contents($root . '/public/admin/_direct_bootstrap.php');
if (!str_contains($frontController, 'ErrorDisplay::configureFromEnvironment();')) {
    $fail('Frontcontroller wertet APP_DEBUG nicht zentral aus');
}
if (!str_contains($directBootstrap, 'ErrorDisplay::configure(false);')) {
    $fail('Authentifizierungsendpunkte müssen Diagnoseausgaben unabhängig von APP_DEBUG abschalten');
}

ErrorDisplay::configure('false');
echo "APP_DEBUG configuration test passed\n";
