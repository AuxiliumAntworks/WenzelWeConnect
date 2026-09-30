<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Env;
use App\Tenancy\TenantTenderActivation;

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Dieses Script ist nur per CLI verfügbar.\n"); }
$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';
Env::load($root.'/.env');
$json = in_array('--json', $argv, true);
$apply = in_array('--apply', $argv, true);
$confirmation = null;
$actorId = 0;
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--confirm=')) $confirmation = substr($argument, 10);
    elseif (str_starts_with($argument, '--actor=')) $actorId = (int)substr($argument, 8);
}
try {
    if ($apply && $confirmation !== 'ACTIVATE_WENZEL_TENDERS_WITHOUT_MAIL_V1') throw new RuntimeException('Schreibmodus benötigt --confirm=ACTIVATE_WENZEL_TENDERS_WITHOUT_MAIL_V1.');
    if ($apply && $actorId <= 0) throw new RuntimeException('Schreibmodus benötigt --actor=<aktive Sysadmin-ID> für das Audit.');
    $activation = new TenantTenderActivation(Database::pdo(), dirname($root).'/private');
    $result = $apply ? $activation->apply($actorId) : $activation->inspect();
    if ($json) echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    else echo ($apply ? 'Ausschreibungsbereich aktiviert; Mailversand bleibt gesperrt.' : 'Aktivierungsstand: '.$result['state']).PHP_EOL;
    $safe = $apply ? (($result['after']['state'] ?? '') === 'active_without_mail') : (bool)($result['can_apply'] ?? false);
    exit($safe ? 0 : 2);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Ausschreibungs-Aktivierung fehlgeschlagen: '.$exception->getMessage().PHP_EOL);
    exit(1);
}
