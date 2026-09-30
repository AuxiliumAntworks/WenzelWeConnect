<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderRolloutCheck;
use App\Tenancy\TenantTenderSchemaInstaller;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur per CLI verfügbar.\n");
}

$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';
Env::load($root.'/.env');

$json = in_array('--json', $argv, true);
$apply = in_array('--apply', $argv, true);
$confirmation = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--confirm=')) {
        $confirmation = substr($argument, 10);
    }
}

try {
    if ($apply && $confirmation !== 'INSTALL_TENANT_TENDER_SCHEMA_V1') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=INSTALL_TENANT_TENDER_SCHEMA_V1.');
    }
    $pdo = Database::pdo();
    $package = $root.'/_database/staged/tenant-tender-workflow';
    $installer = new TenantTenderSchemaInstaller(
        $pdo,
        new TenantTenderRolloutCheck($pdo, $package.'/schema-signatures.json'),
        $package,
        dirname($root).'/private'
    );
    $result = $apply ? $installer->apply() : $installer->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Migration: '.$result['migration'].PHP_EOL;
        echo 'SQL-Anweisungen: '.$result['statements_executed'].PHP_EOL;
        echo 'Workflowtabellen: '.$result['after']['table_counts']['matching'].'/'.$result['after']['table_counts']['expected'].PHP_EOL;
        echo 'Ausschreibungen unverändert/unzugeordnet: '.$result['after']['activation']['tenders_unassigned'].PHP_EOL;
        echo 'Nachweis: '.$result['evidence_directory'].PHP_EOL;
    } else {
        echo 'Strukturmigration möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
        foreach ($result['preconditions'] as $key => $value) {
            echo $key.': '.(is_bool($value) ? ($value ? 'ja' : 'nein') : (string)$value).PHP_EOL;
        }
        echo 'Paket: '.$result['package']['actual_sha256'].PHP_EOL;
    }
    exit($apply || $result['can_apply'] ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ausschreibungs-Strukturmigration fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
