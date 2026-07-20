<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur per CLI verfügbar.\n");
}

$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';

use App\Core\Database;
use App\Core\Env;
use App\Database\MigrationRunner;

Env::load($root.'/.env');
$command = $argv[1] ?? 'status';
$options = array_slice($argv, 2);
$runner = new MigrationRunner(Database::pdo(), $root.'/_database/migrations');

$usage = static function (): void {
    echo "Verwendung:\n";
    echo "  php tools/migrate.php status [--check]\n";
    echo "  php tools/migrate.php migrate [--dry-run]\n";
    echo "  php tools/migrate.php baseline --yes\n";
};

try {
    if ($command === 'status' || $command === 'list') {
        $status = $runner->status();
        echo count($status['applied'])." ausgeführt, ".count($status['pending'])." offen.\n";
        foreach ($status['pending'] as $migration) { echo "  OFFEN  ".$migration['migration']."\n"; }
        if (in_array('--check', $options, true) && $status['pending']) { exit(2); }
        exit(0);
    }
    if ($command === 'migrate') {
        $dryRun = in_array('--dry-run', $options, true);
        $executed = $runner->migrate($dryRun);
        foreach ($executed as $migration) {
            echo ($dryRun ? 'WÜRDE AUSFÜHREN  ' : 'AUSGEFÜHRT  ').$migration['migration'];
            if (!$dryRun) { echo ' ('.$migration['execution_ms'].' ms)'; }
            echo "\n";
        }
        echo count($executed).($dryRun ? " offene Migration(en).\n" : " Migration(en) ausgeführt.\n");
        exit(0);
    }
    if ($command === 'baseline') {
        if (!in_array('--yes', $options, true)) {
            fwrite(STDERR, "Baseline markiert alle vorhandenen Migrationen als ausgeführt, ohne SQL anzuwenden. Mit --yes bestätigen.\n");
            exit(2);
        }
        $recorded = $runner->baseline();
        foreach ($recorded as $migration) { echo "BASELINE  ".$migration."\n"; }
        echo count($recorded)." Migration(en) als bestehender Stand erfasst.\n";
        exit(0);
    }
    $usage();
    exit($command === 'help' || $command === '--help' ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration abgebrochen: '.$exception->getMessage()."\n");
    exit(1);
}
