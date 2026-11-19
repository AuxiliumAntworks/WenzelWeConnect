<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// VIES-Warteschlange des Translogica-Abgleichs (Migration 520, Nutzerentscheidungen Nr. 25/26 vom 19.11.2026).
use App\Services\TranslogicaSyncRunService;
use App\Services\TranslogicaViesQueue;

function tvqCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tvqCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
tvqCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tvqCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_vies_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $queue = new TranslogicaViesQueue($pdo);
    // Ohne Migration: kein Fehler, nichts eingereiht.
    tvqCheck($queue->enqueue(['ATU1']) === 0 && $queue->openCount() === null && $queue->liveStatus() === null && $queue->processBatch(static fn() => [])['status'] === 'migration_required', 'Ohne Migration 520 still');

    App\Services\VatCheckSchemaService::ensure($pdo);
    $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/520_translogica_vies_queue.sql');
    foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    App\Core\DatabaseSchema::forget($pdo);
    $index = $pdo->query("SHOW INDEX FROM customer_vat_checks WHERE Key_name = 'idx_customer_vat_checks_uid'")->fetchAll();
    tvqCheck($queue->available() && count($index) === 2, 'Migration 520 wiederholbar, Index vorhanden');

    // Einreihen: normalisiert, doppelt nur einmal.
    tvqCheck($queue->enqueue(['ATU 5819 8337', 'ATU58198337', 'NL853204883B01', 'EL800471647', 'BE0400000000']) === 4 && $queue->openCount() === 4, 'Einreihen normalisiert');
    // Live-Status (Nutzerauftrag 19.11.2026): vor dem ersten Versuch „noch keine Abfrage“.
    $live = $queue->liveStatus();
    tvqCheck($live === ['open' => 4, 'vies' => 'unknown', 'last_attempt_at' => null, 'last_error' => ''], 'Live-Status vor erstem Versuch '.json_encode($live));
    tvqCheck(str_contains(App\Views\TranslogicaViesStatusRenderer::viesHtml($live), 'noch keine Abfrage') && App\Views\TranslogicaViesStatusRenderer::openText($live) === '4 offen', 'Renderer vor erstem Versuch');

    // Abarbeitung: gültig + zerlegbar → erledigt und gespeichert; nicht erreichbar → erneuter Versuch; nicht zerlegbar → erneuter Versuch;
    // ungültig → erledigt.
    $calls = [];
    $check = static function (string $u) use (&$calls): array {
        $calls[] = $u;
        return match ($u) {
            'ATU58198337' => ['ok' => true, 'valid' => true, 'uid' => $u, 'country_code' => 'AT', 'vat_number' => substr($u, 2), 'name' => 'AGRANA Stärke GmbH', 'address' => "Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien", 'message' => 'ok'],
            'NL853204883B01' => ['ok' => false, 'valid' => false, 'message' => 'VIES konnte nicht erreicht werden.'],
            'EL800471647' => ['ok' => true, 'valid' => true, 'uid' => $u, 'country_code' => 'EL', 'vat_number' => substr($u, 2), 'name' => 'X', 'address' => 'ΘΕΡΜΗ ΑΓΡΟΤ', 'message' => 'ok'],
            default => ['ok' => true, 'valid' => false, 'uid' => $u, 'country_code' => 'BE', 'vat_number' => substr($u, 2), 'message' => 'UID ist laut VIES ungültig.'],
        };
    };
    $other = new PDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $other->query("SELECT GET_LOCK('weconnect_translogica_vies_queue', 0)");
    tvqCheck($queue->processBatch($check)['status'] === 'busy' && $calls === [], 'Sperre gegen parallele Abarbeitung');
    $other->query("SELECT RELEASE_LOCK('weconnect_translogica_vies_queue')");

    $result = $queue->processBatch($check, 2);
    tvqCheck($result['checked'] === 2 && $queue->openCount() >= 2, 'Höchstzahl je Aufruf');
    $result = $queue->processBatch($check);
    $states = $pdo->query('SELECT uid, status, attempts, last_error, next_attempt_at > NOW() AS later FROM translogica_vies_queue ORDER BY uid')->fetchAll(PDO::FETCH_UNIQUE);
    tvqCheck($states['ATU58198337']['status'] === 'done' && $states['BE0400000000']['status'] === 'done', 'Gültig/ungültig erledigt '.json_encode($states));
    tvqCheck($states['NL853204883B01']['status'] === 'pending' && (int)$states['NL853204883B01']['later'] === 1 && str_contains((string)$states['NL853204883B01']['last_error'], 'nicht erreicht'), 'Nicht erreichbar: später erneut');
    tvqCheck($states['EL800471647']['status'] === 'pending' && $states['EL800471647']['last_error'] === 'VIES-Adresse nicht zerlegbar.', 'Nicht zerlegbar: später erneut');
    tvqCheck($queue->processBatch($check)['checked'] === 0, 'Noch nicht fällige Einträge werden nicht abgefragt');
    // Live-Status: letzter Versuch mit „nicht erreicht“ im selben Zeitstempel wie erfolgreiche → gestört, Fehlertext sichtbar.
    $pdo->exec("UPDATE translogica_vies_queue SET last_attempt_at = '2026-11-19 10:00:00'");
    $live = $queue->liveStatus();
    tvqCheck($live['open'] === 2 && $live['vies'] === 'error' && str_contains($live['last_error'], 'nicht erreicht') && $live['last_attempt_at'] === '2026-11-19 10:00:00', 'Live-Status gestört '.json_encode($live));
    $html = App\Views\TranslogicaViesStatusRenderer::viesHtml($live);
    tvqCheck(str_contains($html, 'gestört') && str_contains($html, '19.11.2026 10:00:00') && str_contains($html, 'nicht erreicht'), 'Renderer gestört '.$html);
    // Neuester Versuch erfolgreich bzw. nur „nicht zerlegbar“ → erreichbar, kein Fehlertext.
    $pdo->exec("UPDATE translogica_vies_queue SET last_attempt_at = '2026-11-19 10:01:00' WHERE uid IN ('ATU58198337', 'EL800471647')");
    $live = $queue->liveStatus();
    tvqCheck($live['vies'] === 'ok' && $live['last_error'] === '' && str_contains(App\Views\TranslogicaViesStatusRenderer::viesHtml($live), 'erreichbar'), 'Live-Status erreichbar '.json_encode($live));
    $pdo->exec("UPDATE translogica_vies_queue SET last_attempt_at = '2026-11-19 10:02:00' WHERE uid = 'EL800471647'");
    tvqCheck($queue->liveStatus()['vies'] === 'ok', 'Nicht zerlegbar zählt als erreichbar');
    tvqCheck(App\Views\TranslogicaViesStatusRenderer::openText(['open' => 0, 'vies' => 'ok', 'last_attempt_at' => null, 'last_error' => '']) === 'keine offen', 'Renderer keine offen');
    // Wachsender Abstand: zweiter Fehlversuch 30 Minuten.
    $pdo->exec("UPDATE translogica_vies_queue SET next_attempt_at = NOW() WHERE uid = 'NL853204883B01'");
    $queue->processBatch($check);
    $minutes = (int)$pdo->query("SELECT TIMESTAMPDIFF(MINUTE, NOW(), next_attempt_at) FROM translogica_vies_queue WHERE uid = 'NL853204883B01'")->fetchColumn();
    tvqCheck($minutes >= 29 && $minutes <= 30, 'Abstand wächst: '.$minutes);

    // Gespeicherte Prüfungen: ohne Kunden-ID, Quelle translogica; latestResults liefert gültig/ungültig, nicht die Fehlversuche.
    $stored = $pdo->query("SELECT uid_checked, customer_id, check_source, is_valid FROM customer_vat_checks ORDER BY id")->fetchAll();
    tvqCheck(count($stored) >= 3 && array_unique(array_column($stored, 'check_source')) === ['translogica'] && array_filter(array_column($stored, 'customer_id')) === [], 'Speicherung ohne Kunden-ID '.json_encode($stored));
    $latest = TranslogicaViesQueue::latestResults($pdo);
    tvqCheck($latest['ATU58198337']['valid'] && str_contains($latest['ATU58198337']['address'], '1020 Wien') && $latest['BE0400000000']['valid'] === false && !isset($latest['NL853204883B01']), 'Letzte Prüfung je UID');
    tvqCheck($latest['ATU58198337']['name'] === 'AGRANA Stärke GmbH', 'VIES-Name für die Detailzeile (19.11.2026)');

    // Erneutes Einreihen: erledigte werden wieder fällig, wartende behalten ihren Termin.
    $before = (string)$pdo->query("SELECT next_attempt_at FROM translogica_vies_queue WHERE uid = 'NL853204883B01'")->fetchColumn();
    $queue->enqueue(['ATU58198337', 'NL853204883B01']);
    $states = $pdo->query('SELECT uid, status, next_attempt_at FROM translogica_vies_queue')->fetchAll(PDO::FETCH_UNIQUE);
    tvqCheck($states['ATU58198337']['status'] === 'pending' && $states['NL853204883B01']['next_attempt_at'] === $before, 'Erneutes Einreihen');

    // Schwellwerte (Nutzerauftrag 19.11.2026): Startwerte, Speichern nur Sysadmin, Feldprüfung, Wirkung im Testlauf.
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY, name VARCHAR(120), email VARCHAR(190), status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(80)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED, role_id INT UNSIGNED, PRIMARY KEY(user_id, role_id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales','Kundenbetreuer')");
    $pdo->exec("INSERT INTO users VALUES(5,'Admin','a@example.test','active'),(7,'Ehemalig','b@example.test','inactive'),(8,'Vertrieb','c@example.test','active')");
    $pdo->exec("INSERT INTO user_roles VALUES(5,1),(7,1),(8,2)");
    $pdo->exec("CREATE TABLE offer_settings(id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(120) UNIQUE, setting_value LONGTEXT, setting_type VARCHAR(20), label VARCHAR(255), description TEXT, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $T = App\Services\TranslogicaViesThresholds::class;
    tvqCheck(array_intersect_key($T::load($pdo), ['same' => 0, 'review' => 0]) === ['same' => 92, 'review' => 72], 'Startwerte 92/72');
    foreach ([8, 7] as $denied) {
        try { $T::save($pdo, $denied, '90', '70'); throw new LogicException('Ohne Sysadmin gespeichert'); } catch (RuntimeException $e) { tvqCheck(str_contains($e->getMessage(), 'Sysadmins'), 'Rechteprüfung '.$denied); }
    }
    try { $T::save($pdo, 5, '90', '95'); throw new LogicException('Ungültig gespeichert'); } catch (DomainException $e) { tvqCheck(array_keys(json_decode($e->getMessage(), true)) === ['review'], 'Prüffall ab muss kleiner sein'); }
    try { $T::save($pdo, 5, 'abc', ''); throw new LogicException('Ungültig gespeichert'); } catch (DomainException $e) { tvqCheck(array_keys(json_decode($e->getMessage(), true)) === ['same', 'review'], 'Zahlenprüfung'); }
    tvqCheck($T::load($pdo)['same'] === 92, 'Ungültiges nicht gespeichert');
    $T::save($pdo, 5, '95', '60');
    tvqCheck(array_intersect_key($T::load($pdo), ['same' => 0, 'review' => 0]) === ['same' => 95, 'review' => 60] && $T::load($pdo)['set_by'] === 5, 'Gespeichert');
    $pdo->exec("UPDATE offer_settings SET setting_value = '{\"same\":10,\"review\":50}' WHERE setting_key = 'translogica_vies_thresholds'");
    tvqCheck($T::load($pdo)['same'] === 92, 'Defekter Wert fällt auf Startwerte zurück');
    $T::save($pdo, 5, '92', '72');

    // Testlauf reiht UIDs ohne Prüfung ein (Ausschnitt: Tabellen für den WeConnect-Stand).
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_tenants(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(120)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind'),(3,'wecombi','WeCombi')");
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2),uid_number VARCHAR(50),customer_type_code VARCHAR(30),uid_absence_reason VARCHAR(32)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,address_type VARCHAR(20),name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_external_ids(id INT AUTO_INCREMENT PRIMARY KEY,source VARCHAR(30),customer_id INT UNSIGNED,customer_address_id INT UNSIGNED NULL,source_customer_number VARCHAR(100),external_address_id VARCHAR(190),is_active TINYINT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_system_numbers(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,system_code VARCHAR(20),customer_number VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_contacts(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,first_name VARCHAR(120),last_name VARCHAR(120),email VARCHAR(190),status VARCHAR(20)) ENGINE=InnoDB");
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/518_translogica_sync_preview.sql')) as $sql) { $pdo->exec($sql); }
    App\Core\DatabaseSchema::forget($pdo);
    $row = static fn(array $o): array => $o + ['cfg_company_id' => '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96', 'tl_no' => '1000', 'address_id' => 'A1', 'match_code' => '', 'name1' => 'Muster GmbH', 'name2' => '',
        'street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz', 'country' => 'AT', 'eu' => 1, 'uid' => 'ATU12345678', 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 2, 'last_invoice' => '2026-10-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $addresses = [$row([]), $row(['tl_no' => '2000', 'address_id' => 'A2', 'uid' => 'DE123456789', 'country' => 'DE']), $row(['tl_no' => '3000', 'address_id' => 'A3', 'uid' => 'ATU58198337', 'street' => 'Conrathstrasse 7', 'zip' => '3950', 'city' => 'Gmünd'])];
    $runs = new TranslogicaSyncRunService($pdo);
    $runs->enqueue(1);
    $done = $runs->processNext(static fn(): array => ['addresses' => $addresses, 'contacts' => []]);
    tvqCheck($done['status'] === 'completed' && $done['vies_queued'] === 1, 'Testlauf reiht nur fehlende VIES-Adressländer ein '.json_encode($done));
    tvqCheck((string)$pdo->query("SELECT status FROM translogica_vies_queue WHERE uid = 'ATU12345678'")->fetchColumn() === 'pending'
        && $pdo->query("SELECT COUNT(*) FROM translogica_vies_queue WHERE uid = 'DE123456789'")->fetchColumn() == 0, 'DE nicht eingereiht');
    $page = $runs->page((int)$done['run_id'], 1, '', '', 1, 50);
    $agrana = array_values(array_filter($page['rows'], static fn(array $r): bool => $r['tl_customer_no'] === '3000'))[0];
    tvqCheck(($done['vies_thresholds'] ?? null) === ['same' => 92, 'review' => 72], 'Schwellwerte im Laufergebnis');
    tvqCheck($agrana['category'] === 'vies' && $agrana['payload']['plan']['main_source'] === 'vies' && $agrana['payload']['plan']['tl_billing'] === true && $page['counts']['vies'] === 1, 'Ergebnisseite mit Kategorie VIES abweichend');
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
echo "Translogica-VIES-Warteschlange (MariaDB): Migration 520 wiederholbar, Einreihen, Sperre, Drosselung, Wiederholung mit wachsendem Abstand, Speicherung ohne Kunden-ID, letzte Prüfung je UID und Einreihen aus dem Testlauf sowie Schwellwerte (Startwerte, Rechte, Prüfung, Rückfall) und Live-Status (unbekannt/gestört/erreichbar) geprüft.\n";
