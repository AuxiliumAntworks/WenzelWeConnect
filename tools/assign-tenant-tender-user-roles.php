<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderUserRoleAssignment;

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
    if ($apply && $confirmation !== 'ASSIGN_TENDER_USER_ROLES_V1') {
        throw new RuntimeException('Schreibmodus benötigt --confirm=ASSIGN_TENDER_USER_ROLES_V1.');
    }
    if ($apply && $actorId <= 0) {
        throw new RuntimeException('Schreibmodus benötigt --actor=<aktive Sysadmin-ID> für das Audit.');
    }
    $assignment = new TenantTenderUserRoleAssignment(Database::pdo(), dirname($root).'/private');
    $result = $apply ? $assignment->apply($actorId) : $assignment->inspect();
    if ($json) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($apply) {
        echo 'Neu zugeordnete Benutzerrollen: '.$result['assignments_created'].PHP_EOL;
        echo 'Vollständig zugeordnet: '.$result['assignments_total'].PHP_EOL;
        echo 'Nachweis: '.$result['evidence_directory'].PHP_EOL;
    } else {
        echo 'Aktive/geplante Benutzer: '.$result['active_users'].'/'.$result['planned_users'].PHP_EOL;
        echo 'Offen/bereits korrekt/Probleme: '.count($result['pending']).'/'.count($result['already_exact']).'/'.count($result['problems']).PHP_EOL;
        echo 'Zuordnung möglich: '.($result['can_apply'] ? 'ja' : 'nein').PHP_EOL;
    }
    $safe = $apply ? (bool)($result['after']['can_apply'] ?? false) : (bool)($result['can_apply'] ?? false);
    exit($safe ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ausschreibungs-Benutzerrollen fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
