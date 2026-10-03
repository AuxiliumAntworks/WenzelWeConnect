<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferApprovalTransitionInventory;

require dirname(__DIR__).'/app/bootstrap.php';
Env::load(dirname(__DIR__).'/.env');

$json = in_array('--json', $argv, true);
$tenantId = null;
foreach ($argv as $argument) {
    if (str_starts_with($argument,'--tenant=')) $tenantId = (int)substr($argument,9);
}

try {
    $result = (new TenantOfferApprovalTransitionInventory(Database::pdo(),dirname(__DIR__)))->inspect($tenantId);
    if ($json) {
        echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    } else {
        echo 'Modus: Nur-Lese-Prüfung'.PHP_EOL;
        echo 'Historische Freigabe-/Anforderungsfälle: '.$result['counts']['total'].PHP_EOL;
        echo 'Bereits aktuell gebunden: '.$result['counts']['already_bound_current'].PHP_EOL;
        echo 'Kompatiblen Bestandsübergang vorbereiten: '.$result['requires_compatible_transition'].PHP_EOL;
        echo 'Die Prüfung fordert keine neue Freigaberunde an und erteilt keine Aktivierungsfreigabe.'.PHP_EOL;
        echo 'Manuell zu prüfende Bindungen: '.$result['requires_manual_review'].PHP_EOL;
        foreach ($result['cases'] as $case) {
            echo '#'.$case['offer_id'].' '.$case['offer_number'].' | '.$case['approval_status'].' | '.$case['classification'].' | '.$case['next_action'].PHP_EOL;
        }
    }
    exit($result['requires_manual_review'] === 0 ? 0 : 2);
} catch (Throwable $error) {
    fwrite(STDERR,'Historische Freigabeprüfung fehlgeschlagen: '.$error->getMessage().PHP_EOL);
    exit(1);
}
