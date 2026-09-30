<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderPermissionCatalogInstaller;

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
    if ($apply && $confirmation !== 'PREPARE_TENDER_PERMISSION_CATALOG_V1') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=PREPARE_TENDER_PERMISSION_CATALOG_V1.');
    }
    $installer = new TenantTenderPermissionCatalogInstaller(Database::pdo(), dirname($root).'/private');
    $result = $apply ? $installer->apply() : $installer->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Neu angelegte Ausschreibungsbereiche: '.$result['catalog_entries_created'].PHP_EOL;
        echo 'Katalogeinträge gesamt: '.$result['catalog_entries_total'].PHP_EOL;
        echo 'Freigaben/Rollenrechte/Ausnahmen: '.$result['scopes_enabled'].'/'.$result['role_permissions_created'].'/'.$result['user_overrides_created'].PHP_EOL;
        echo 'Nachweis: '.$result['evidence_directory'].PHP_EOL;
    } else {
        echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL;
        echo 'Vorhanden/fehlend/aktiv: '.count($result['catalog']['existing']).'/'.count($result['catalog']['missing']).'/'.count($result['catalog']['enabled']).PHP_EOL;
        echo 'Bestehende Rechtezuordnungen: '.$result['permissions']['total'].PHP_EOL;
        echo 'Vorbereitung möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $safe = $apply ? (bool)($result['after']['can_apply'] ?? false) : (bool)($result['can_apply'] ?? false);
    exit($safe ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ausschreibungs-Rechtekatalog fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
