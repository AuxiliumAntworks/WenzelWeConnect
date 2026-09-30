<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}
$root = dirname(__DIR__);
require_once $root.'/app/Core/PhpRuntime.php';
if (!\App\Core\PhpRuntime::supports(PHP_VERSION)) {
    fwrite(STDERR, "Eine stabile PHP-Version der Reihe 8.5.x ist erforderlich. Auf dem Plesk-Host verwenden: /opt/plesk/php/8.5/bin/php tools/recover-offer-freight-snapshots.php [Optionen]\n");
    exit(1);
}

require $root.'/app/bootstrap.php';

use App\Core\Database;
use App\Core\Env;
use App\Services\OfferFreightSnapshotRecoveryService;

Env::load($root.'/.env');
$apply = in_array('--apply', $argv, true);
$remote = in_array('--remote', $argv, true);
$localTest = in_array('--local-test', $argv, true);
$json = in_array('--json', $argv, true);
$offerId = null;
$confirmation = '';
foreach ($argv as $argument) {
    if (str_starts_with($argument, '--offer=')) {
        $value = substr($argument, 8);
        if (filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) === false) {
            fwrite(STDERR, "Ungueltige --offer-ID.\n");
            exit(1);
        }
        $offerId = (int)$value;
    }
    if (str_starts_with($argument, '--confirm=')) {
        $confirmation = substr($argument, 10);
    }
}
if ($apply && $confirmation !== 'RECOVER_SAVED_OFFER_SNAPSHOTS') {
    fwrite(STDERR, "Schreiblauf abgebrochen: --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS fehlt.\n");
    exit(1);
}
if ($remote && $localTest) {
    fwrite(STDERR, "--remote und --local-test koennen nicht kombiniert werden.\n");
    exit(1);
}

try {
    $pdo = $localTest ? offerFreightRecoveryLocalTestPdo() : ($remote ? offerFreightRecoveryRemotePdo() : Database::pdo());
    $result = (new OfferFreightSnapshotRecoveryService($pdo))->run($apply, $offerId);
    if ($json) {
        fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    } else {
        fwrite(STDOUT, sprintf(
            "%s: %d Angebote, %d aktive Matrixbausteine, %d Frachtpositionen.\n",
            $apply ? 'Reparatur' : 'Pruefung',
            $result['offers_scanned'],
            $result['active_freight_blocks'],
            $result['lines_scanned']
        ));
        fwrite(STDOUT, sprintf(
            "Vollstaendig: %d; reparierbar: %d in %d Angeboten; repariert: %d; inaktiv-historisch: %d; manuell zu pruefen: %d.\n",
            $result['lines_complete'],
            $result['lines_repairable'],
            $result['repairable_offers'],
            $result['lines_repaired'],
            $result['lines_inactive'],
            $result['lines_review_required']
        ));
        fwrite(STDOUT, sprintf(
            "Mandantenzuordnungen offen/gesetzt: %d/%d; Zeilen angelegt: %d; Zellen verbunden/auf Matrixzeile umgesetzt/verwaist uebernommen/angelegt: %d/%d/%d/%d.\n",
            $result['matrix_tenant_assignments_pending'],
            $result['matrix_tenant_assignments_applied'],
            $result['rows_created'],
            $result['cells_linked'],
            $result['cell_rows_relinked'],
            $result['orphan_cells_adopted'],
            $result['cells_created']
        ));
        foreach ($result['issue_counts'] as $code => $count) {
            fwrite(STDOUT, 'Pruefpunkt '.$code.': '.$count."\n");
        }
        foreach ($result['repair_groups'] as $group) {
            fwrite(STDOUT, sprintf(
                "Exakt reparierbar in Angebot %d: %d Positionen.\n",
                (int)$group['offer_id'],
                (int)$group['affected_line_count']
            ));
        }
        if ($result['issues']) {
            fwrite(STDOUT, "Konkrete IDs stehen in der Ausgabe mit --json; fachliche Werte werden nicht ausgegeben.\n");
        }
    }
    exit($result['issues'] ? 2 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Frachtstand-Pruefung fehlgeschlagen: '.$error->getMessage()."\n");
    exit(1);
}

function offerFreightRecoveryLocalTestPdo(): PDO
{
    if (!function_exists('posix_geteuid')) {
        throw new RuntimeException('POSIX-Unterstützung für die lokale Testinstanz fehlt.');
    }
    $uid = posix_geteuid();
    $databaseRuntime = '/private/tmp/weconnect-mariadb-'.$uid;
    $webRuntime = '/private/tmp/weconnect-web-'.$uid;
    foreach ([$databaseRuntime, $webRuntime] as $runtime) {
        if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime) !== $uid) {
            throw new RuntimeException('Unsicheres lokales Testverzeichnis.');
        }
    }
    if (trim((string)@file_get_contents($databaseRuntime.'/instance-marker')) !== 'weconnect-local-synthetic-only-v1'
        || trim((string)@file_get_contents($webRuntime.'/instance-marker')) !== 'weconnect-local-web-synthetic-only-v1') {
        throw new RuntimeException('Lokale Testmarkierung fehlt.');
    }
    $manifest = json_decode((string)@file_get_contents($webRuntime.'/ready.json'), true);
    $environment = parse_ini_file($webRuntime.'/site/.env', false, INI_SCANNER_RAW);
    if (!is_array($manifest) || ($manifest['synthetic_only'] ?? false) !== true || !is_array($environment)) {
        throw new RuntimeException('Lokaler synthetischer Testbestand ist nicht bereit.');
    }
    $database = trim((string)($environment['DB_DATABASE'] ?? ''));
    $username = trim((string)($environment['DB_USERNAME'] ?? ''));
    $password = (string)($environment['DB_PASSWORD'] ?? '');
    if (!preg_match('/^weconnect_web_[a-f0-9]{12}$/D', $database)
        || $database !== (string)($manifest['database'] ?? '')
        || !preg_match('/^wc_web_[a-f0-9]{12}$/D', $username)
        || $password === '') {
        throw new RuntimeException('Lokale Testdatenbank ist nicht eindeutig ausgewiesen.');
    }
    $pdo = new PDO(
        'mysql:unix_socket='.$databaseRuntime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]
    );
    $server = $pdo->query('SELECT DATABASE() database_name,@@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
    if (!$server || (string)$server['database_name'] !== $database
        || realpath((string)$server['datadir']) !== realpath($databaseRuntime.'/data')
        || (int)$server['socket_only'] !== 1 || (string)$server['events'] !== 'OFF') {
        throw new RuntimeException('Falsche lokale Datenbankinstanz.');
    }
    return $pdo;
}

function offerFreightRecoveryRemotePdo(): PDO
{
    $host = trim((string)Env::get('DB_HOST_REMOTE', ''));
    $port = trim((string)Env::get('DB_PORT_REMOTE', '3306')) ?: '3306';
    $database = trim((string)Env::get('DB_DATABASE_REMOTE', ''));
    $username = trim((string)Env::get('DB_USERNAME_REMOTE', ''));
    if ($host === '' || $database === '' || $username === '') {
        throw new RuntimeException('Remote-DB-Konfiguration ist unvollständig.');
    }
    return new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        (string)Env::get('DB_PASSWORD_REMOTE', ''),
        [
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]
    );
}
