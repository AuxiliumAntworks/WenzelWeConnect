<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderHistoricalAssignment;
use App\Tenancy\TenantTenderRolloutCheck;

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
    if ($apply && $confirmation !== 'ASSIGN_EXISTING_TENDERS_TO_WENZEL_V1') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=ASSIGN_EXISTING_TENDERS_TO_WENZEL_V1.');
    }
    $pdo = Database::pdo();
    $assignment = new TenantTenderHistoricalAssignment(
        $pdo,
        new TenantTenderRolloutCheck($pdo, $root.'/_database/staged/tenant-tender-workflow/schema-signatures.json'),
        dirname($root).'/private'
    );
    $result = $apply ? $assignment->apply() : $assignment->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Wenzel neu zugeordnete Ausschreibungen: '.$result['assigned'].PHP_EOL;
        echo 'Wenzel-Gesamtbestand: '.$result['after']['counts']['owned_by_target'].PHP_EOL;
        echo 'Unzugeordnet/Fremdmandant: '.$result['after']['counts']['unassigned'].'/'.$result['after']['counts']['owned_by_other'].PHP_EOL;
        echo 'Arbeitsbereiche/Scopes/Workflowzeilen: '.$result['after']['safety']['ready_workspaces'].'/'.$result['after']['safety']['enabled_tender_scopes'].'/'.$result['after']['safety']['workflow_rows'].PHP_EOL;
        echo 'Nachweis: '.$result['evidence_directory'].PHP_EOL;
    } else {
        echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL;
        echo 'Bestand/Ziel/unzugeordnet/fremd: '.$result['counts']['total'].'/'.$result['counts']['owned_by_target'].'/'.$result['counts']['unassigned'].'/'.$result['counts']['owned_by_other'].PHP_EOL;
        echo 'Arbeitsbereiche/Scopes/Workflowzeilen: '.$result['safety']['ready_workspaces'].'/'.$result['safety']['enabled_tender_scopes'].'/'.$result['safety']['workflow_rows'].PHP_EOL;
        echo 'Übernahme möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $canApply = $apply ? (bool)$result['after']['can_apply'] : (bool)$result['can_apply'];
    exit($canApply ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Wenzel-Ausschreibungszuordnung fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
