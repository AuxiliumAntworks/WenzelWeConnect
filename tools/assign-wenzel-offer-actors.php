<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferActorBootstrap;
use App\Tenancy\TenantOfferRolloutCheck;

require dirname(__DIR__).'/app/bootstrap.php';
Env::load(dirname(__DIR__).'/.env');

$json = in_array('--json', $argv, true);
$apply = in_array('--apply', $argv, true);
$confirmation = null;
foreach ($argv as $argument) if (str_starts_with($argument, '--confirm=')) $confirmation = substr($argument, 10);

try {
    $pdo = Database::pdo();
    $schema = (new TenantOfferRolloutCheck($pdo, dirname(__DIR__).'/_database/staged/tenant-offer-foundations/schema-signatures.json'))->run();
    if (!$schema['schema_compatible']) throw new RuntimeException('Schemastruktur ist nicht freigegeben; Kontakt-/Erstellerübernahme abgebrochen.');
    if ($apply && $confirmation !== 'ASSIGN_EXISTING_OFFER_ACTORS_TO_WENZEL') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=ASSIGN_EXISTING_OFFER_ACTORS_TO_WENZEL.');
    }
    $bootstrap = new TenantOfferActorBootstrap($pdo);
    $result = $apply ? $bootstrap->apply() : $bootstrap->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Interne Kontakte neu zugeordnet: '.$result['inserted']['internal_contacts'].PHP_EOL;
        echo 'Angebotsersteller neu zugeordnet: '.$result['inserted']['creators'].PHP_EOL;
        echo 'Kundenbetreuerzuordnungen neu angelegt: '.$result['inserted']['sales_assignments'].PHP_EOL;
        echo 'Arbeitsbereiche aktiviert: '.$result['after']['ready_workspaces'].PHP_EOL;
    } else {
        echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL;
        echo 'Interne Kontakte: '.$result['internal_contacts']['registered'].'/'.$result['internal_contacts']['source'].', fehlend '.$result['internal_contacts']['missing'].PHP_EOL;
        echo 'Angebotsersteller: '.$result['creators']['registered_correct'].'/'.$result['creators']['source_offers'].', fehlend '.$result['creators']['missing'].PHP_EOL;
        echo 'Kundenbetreuerzuordnungen: '.($result['sales_assignments']['derived']-$result['sales_assignments']['missing']).'/'.$result['sales_assignments']['derived'].', fehlend '.$result['sales_assignments']['missing'].PHP_EOL;
        echo 'Arbeitsbereiche aktiviert: '.$result['ready_workspaces'].PHP_EOL;
        echo 'Übernahme möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $canApply = $apply ? $result['after']['can_apply'] : $result['can_apply'];
    exit($canApply ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Wenzel-Kontakt-/Erstellerzuordnung fehlgeschlagen: '.$e->getMessage().PHP_EOL);
    exit(1);
}
