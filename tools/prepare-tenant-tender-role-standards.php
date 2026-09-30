<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderRoleStandardInstaller;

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
$actorId = 0;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--confirm=')) {
        $confirmation = substr($argument, 10);
    } elseif (str_starts_with($argument, '--actor=')) {
        $actorId = (int)substr($argument, 8);
    }
}

try {
    if ($apply && $confirmation !== 'PREPARE_TENDER_ROLE_STANDARDS_V1') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=PREPARE_TENDER_ROLE_STANDARDS_V1.');
    }
    if ($apply && $actorId <= 0) {
        throw new RuntimeException('Schreibmodus benötigt --actor=<aktive Sysadmin-ID> für das Audit.');
    }
    $installer = new TenantTenderRoleStandardInstaller(Database::pdo(), dirname($root).'/private');
    $result = $apply ? $installer->apply($actorId) : $installer->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Neu angelegte Mandantenrollen: '.$result['roles_created'].PHP_EOL;
        echo 'Neu angelegte Ausschreibungs-Rollenrechte: '.$result['role_permissions_created'].PHP_EOL;
        echo 'Aktive Bereiche/Benutzerzuordnungen: '.$result['scopes_enabled'].'/'.$result['user_assignments_created'].PHP_EOL;
        echo 'Nachweis: '.$result['evidence_directory'].PHP_EOL;
    } else {
        echo 'Zielmandant: '.$result['tenant']['code'].' (#'.$result['tenant']['id'].')'.PHP_EOL;
        echo 'Fehlende Rollen/Rechte: '.count($result['roles']['missing']).'/'.count($result['permissions']['missing']).PHP_EOL;
        echo 'Konflikte: '.(count($result['roles']['conflicts']) + count($result['permissions']['conflicts'])).PHP_EOL;
        echo 'Vorbereitung möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $safe = $apply ? (bool)($result['after']['can_apply'] ?? false) : (bool)($result['can_apply'] ?? false);
    exit($safe ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ausschreibungs-Rollenstandards fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
