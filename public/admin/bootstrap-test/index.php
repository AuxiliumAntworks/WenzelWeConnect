<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');

$adminDir = realpath(__DIR__ . '/..');
$projectRoot = realpath(__DIR__ . '/../../..');
$bootstrap = $projectRoot ? $projectRoot . '/app/bootstrap.php' : '';

echo "Admin bootstrap test: START\n";
echo "PHP: " . PHP_VERSION . "\n";
echo "SCRIPT_FILENAME: " . ($_SERVER['SCRIPT_FILENAME'] ?? '') . "\n";
echo "Admin dir: " . ($adminDir ?: 'not found') . "\n";
echo "Project root: " . ($projectRoot ?: 'not found') . "\n";
echo "Expected bootstrap: " . $bootstrap . "\n";
echo "Bootstrap exists: " . (is_file($bootstrap) ? 'YES' : 'NO') . "\n";

if (!is_file($bootstrap)) {
    http_response_code(500);
    exit("STOP: app/bootstrap.php wurde nicht gefunden.\n");
}

require_once $bootstrap;
echo "Require bootstrap: OK\n";

if (class_exists('App\\Core\\Env')) {
    \App\Core\Env::load($projectRoot . '/.env');
    \App\Tenancy\TenantDomain::enforceWorkspaceLock($_SERVER, \App\Core\Database::optionalPdo());
    echo "Env class/load: OK\n";
} else {
    echo "Env class: FEHLT\n";
}

echo "Admin bootstrap test: OK\n";
