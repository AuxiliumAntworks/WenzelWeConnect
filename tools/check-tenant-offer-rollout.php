<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferRolloutCheck;

require dirname(__DIR__).'/app/bootstrap.php';
Env::load(dirname(__DIR__).'/.env');

$json = in_array('--json', $argv, true);
$contactNotifications = in_array('--contact-notifications', $argv, true);
try {
    $result = (new TenantOfferRolloutCheck(
        Database::pdo(),
        dirname(__DIR__).'/_database/staged/'.($contactNotifications ? 'tenant-offer-contact-notifications' : 'tenant-offer-foundations').'/schema-signatures.json'
    ))->run();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
    } else {
        echo 'Schemastruktur: '.($result['schema_compatible'] ? 'kompatibel' : 'abweichend').PHP_EOL;
        echo 'Tabellen: '.$result['table_counts']['matching'].'/'.$result['table_counts']['expected'].' passend'.PHP_EOL;
        if ($result['nonmatching_tables'] !== []) echo 'Abweichend/fehlend: '.implode(', ', $result['nonmatching_tables']).PHP_EOL;
        foreach ($result['activation'] as $label => $count) echo $label.': '.($count ?? 'nicht vorhanden').PHP_EOL;
    }
    exit($result['schema_compatible'] ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Mandanten-Angebotsprüfung fehlgeschlagen: '.$e->getMessage().PHP_EOL);
    exit(1);
}
