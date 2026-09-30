<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferResourceOwnership;
use App\Tenancy\TenantOfferRolloutCheck;

require dirname(__DIR__).'/app/bootstrap.php';
Env::load(dirname(__DIR__).'/.env');

$json = in_array('--json', $argv, true);
$apply = in_array('--apply', $argv, true);
$confirmation = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--confirm=')) $confirmation = substr($argument, 10);
}

try {
    $pdo = Database::pdo();
    $schema = (new TenantOfferRolloutCheck(
        $pdo,
        dirname(__DIR__).'/_database/staged/tenant-offer-foundations/schema-signatures.json'
    ))->run();
    if (!$schema['schema_compatible']) throw new RuntimeException('Schemastruktur ist nicht freigegeben; Ressourcenübernahme abgebrochen.');
    if ($apply && $confirmation !== 'ASSIGN_EXISTING_OFFER_RESOURCES_TO_WENZEL') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=ASSIGN_EXISTING_OFFER_RESOURCES_TO_WENZEL.');
    }

    $ownership = new TenantOfferResourceOwnership($pdo);
    $result = $apply ? $ownership->apply() : $ownership->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Wenzel-Ressourcen neu zugeordnet: '.$result['inserted']['total'].PHP_EOL;
        foreach ($result['inserted']['by_kind'] as $kind => $count) echo $kind.': '.$count.PHP_EOL;
        echo 'Arbeitsbereiche aktiviert: '.$result['after']['ready_workspaces'].PHP_EOL;
        echo 'Explizite Freigaben: '.$result['after']['existing_grants'].PHP_EOL;
    } else {
        echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL;
        foreach ($result['resources'] as $kind => $row) {
            echo $kind.': Bestand '.$row['source'].', Zielbesitz '.$row['owned_by_target'].', fehlend '.$row['missing'].PHP_EOL;
        }
        echo 'Gesamtbestand: '.$result['totals']['source'].PHP_EOL;
        echo 'Noch zuzuordnen: '.$result['totals']['missing'].PHP_EOL;
        echo 'Fremdbesitz: '.$result['totals']['owned_by_other'].PHP_EOL;
        echo 'Verwaiste Registereinträge: '.$result['totals']['orphaned'].PHP_EOL;
        echo 'Arbeitsbereiche aktiviert: '.$result['ready_workspaces'].PHP_EOL;
        echo 'Übernahme möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $canApply = $apply ? $result['after']['can_apply'] : $result['can_apply'];
    exit($canApply ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Wenzel-Ressourcenzuordnung fehlgeschlagen: '.$e->getMessage().PHP_EOL);
    exit(1);
}
