<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantOfferRoleStandardPreview;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Nur per CLI verfügbar.'); }
$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';
try {
    $mode = null; $json = false;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--json') $json = true;
        elseif (str_starts_with($arg, '--external-scope=') && $mode === null) $mode = substr($arg, 17);
        else throw new InvalidArgumentException('Unbekanntes Argument. Nur --external-scope=own|all_read|all_write und --json; kein Schreibmodus.');
    }
    if ($mode === null) throw new InvalidArgumentException('Bestätigten Kundenbetreuer-Startwert mit --external-scope angeben.');
    Env::load($root.'/.env');
    $report = (new TenantOfferRoleStandardPreview(Database::pdo()))->run($mode);
    if ($json) echo json_encode($report, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
    else {
        echo 'Nur-Lese-Vorschau Wenzel; keine Aktivierung oder Rechteänderung.'.PHP_EOL;
        foreach ($report['roles'] as $role) echo $role['label'].': '.$role['allowed_actions'].'/39 Standardaktionen erlaubt; '.$role['assigned_users'].' bestehende Zuordnungen.'.PHP_EOL;
        echo 'Fehlend: '.json_encode($report['missing']).PHP_EOL;
        echo 'Konflikte: '.count($report['conflicts']).PHP_EOL;
        echo 'Inaktive Vorbereitung möglich: '.($report['inactive_preparation_possible'] ? 'ja' : 'nein').PHP_EOL;
    }
    exit($report['inactive_preparation_possible'] ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Angebots-Rollenvorschau fehlgeschlagen: '.$e->getMessage().PHP_EOL);
    exit(1);
}
