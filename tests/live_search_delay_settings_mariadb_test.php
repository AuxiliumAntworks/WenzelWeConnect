<?php
declare(strict_types=1);

// Nutzerauftrag 26.11.2026: Livesuche-Verzögerung (ein Wert für alle Mandanten, nur Sysadmin) gegen die isolierte MariaDB.
// Nutzt nur den Socket aus tools/local-test/mariadb.sh, legt eine Zufallsdatenbank an und löscht sie wieder.
// Tabellendefinitionen entsprechen dem Produktivstand vom 26.11.2026 (gekürzt auf die verwendeten Spalten).
require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\LiveSearchDelaySettings as Delay;

$socket = getenv('WECONNECT_TEST_MARIADB_SOCKET') ?: '/private/tmp/weconnect-mariadb-'.posix_getuid().'/mysql.sock';
if (!file_exists($socket)) { fwrite(STDERR, "MariaDB-Testinstanz fehlt: $socket\n"); exit(1); }
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$admin = new PDO('mysql:unix_socket='.$socket.';charset=utf8mb4', get_current_user(), '', $options);
$db = 'wc_livesearch_'.bin2hex(random_bytes(4));
$admin->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void { if (!$ok) { $failures++; fwrite(STDERR, "FAIL: $label\n"); } };
$fresh = static fn(): PDO => new PDO('mysql:unix_socket='.$socket.';dbname='.$db.';charset=utf8mb4', get_current_user(), '', $options);
$throws = static function (callable $fn, string $class): bool { try { $fn(); return false; } catch (Throwable $e) { return $e instanceof $class; } };
try {
    $pdo = $fresh();
    $pdo->exec("CREATE TABLE offer_settings (id int(10) unsigned NOT NULL AUTO_INCREMENT, setting_key varchar(100) NOT NULL,
        setting_value longtext DEFAULT NULL, setting_type varchar(50) NOT NULL DEFAULT 'text', label varchar(150) NOT NULL,
        description text DEFAULT NULL, is_active tinyint(1) NOT NULL DEFAULT 1, created_at datetime NOT NULL, updated_at datetime NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY setting_key (setting_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE audit_logs (id bigint(20) unsigned NOT NULL AUTO_INCREMENT, user_id int(10) unsigned DEFAULT NULL,
        event_type varchar(100) NOT NULL, entity_type varchar(100) DEFAULT NULL, entity_id varchar(100) DEFAULT NULL,
        ip_address varchar(45) DEFAULT NULL, user_agent text DEFAULT NULL,
        old_data longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(old_data)),
        new_data longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(new_data)),
        message text DEFAULT NULL, created_at datetime NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE users (id int(10) unsigned NOT NULL AUTO_INCREMENT, name varchar(190) NOT NULL,
        status enum('invited','active','locked','disabled') NOT NULL DEFAULT 'invited', PRIMARY KEY (id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles (id int(10) unsigned NOT NULL AUTO_INCREMENT, name varchar(100) NOT NULL, code varchar(80) NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY code (code)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles (user_id int(10) unsigned NOT NULL, role_id int(10) unsigned NOT NULL, PRIMARY KEY (user_id, role_id)) ENGINE=InnoDB");
    // 1 Sysadmin, 2 Superadmin, 3 gesperrter Sysadmin, 4 normaler Benutzer, 5 Sysadmin mit späterem Rollenentzug
    $pdo->exec("INSERT INTO users (id,name,status) VALUES (1,'Sys','active'),(2,'Super','active'),(3,'Gesperrt','locked'),(4,'Normal','active'),(5,'Entzug','active')");
    $pdo->exec("INSERT INTO roles (id,name,code) VALUES (1,'Sysadmin','sysadmin'),(2,'Superadmin','superadmin'),(3,'Vertrieb','sales')");
    $pdo->exec("INSERT INTO user_roles VALUES (1,1),(2,2),(3,1),(4,3),(5,1)");

    // Grundwert ohne gespeicherte Einstellung und bei fehlender Verbindung
    $check(Delay::delay($pdo) === 300, 'Grundwert 300 ohne Eintrag');
    $check(Delay::delay(null) === 300, 'Grundwert 300 ohne Verbindung');

    // Gültigkeit
    foreach (['100', '300', '1000', ' 450 '] as $ok) $check(Delay::valid($ok), "gültig: $ok");
    foreach (['', '99', '1001', '-200', '3.5', '300ms', 'abc', '00099', '10000'] as $bad) $check(!Delay::valid($bad), "ungültig: $bad");

    // Ungültige Eingabe speichert nichts
    $check($throws(fn() => Delay::save($fresh(), 1, '50'), InvalidArgumentException::class), 'zu klein abgelehnt');
    $check($throws(fn() => Delay::save($fresh(), 1, '1500'), InvalidArgumentException::class), 'zu groß abgelehnt');
    $check((int)$pdo->query('SELECT COUNT(*) FROM offer_settings')->fetchColumn() === 0, 'nichts gespeichert bei ungültiger Eingabe');

    // Nur aktive Sysadmins
    foreach ([2 => 'Superadmin', 3 => 'gesperrter Sysadmin', 4 => 'normaler Benutzer', 0 => 'ohne Benutzer'] as $actor => $label) {
        $check($throws(fn() => Delay::save($fresh(), $actor, '400'), DomainException::class), "abgelehnt: $label");
    }
    $check((int)$pdo->query('SELECT COUNT(*) FROM offer_settings')->fetchColumn() === 0, 'nichts gespeichert ohne Sysadmin');
    $check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 0, 'kein Protokoll ohne Speicherung');

    // Sysadmin speichert; Wert und Protokoll atomar
    $conn = $fresh();
    $check(Delay::delay($conn) === 300, 'vor dem Speichern 300');
    $check(Delay::save($conn, 1, ' 450 ') === 450, 'Sysadmin speichert 450');
    $check(Delay::delay($conn) === 450, 'Lesecache nach Speichern erneuert');
    $check(Delay::delay($fresh()) === 450, 'neuer Request liest 450');
    $row = $pdo->query("SELECT setting_value, setting_type, is_active FROM offer_settings WHERE setting_key='live_search_delay_ms'")->fetch();
    $check($row['setting_value'] === '450' && $row['setting_type'] === 'number' && (int)$row['is_active'] === 1, 'Einstellung gespeichert');
    $log = $pdo->query("SELECT user_id, event_type, entity_id, new_data FROM audit_logs ORDER BY id DESC LIMIT 1")->fetch();
    $data = json_decode((string)$log['new_data'], true);
    $check((int)$log['user_id'] === 1 && $log['event_type'] === 'settings.live_search_delay.updated' && $log['entity_id'] === 'live_search_delay_ms'
        && $data === ['before' => null, 'after' => '450'], 'Protokoll mit vorher/nachher');
    $check(Delay::save($fresh(), 5, '300') === 300, 'zweiter Sysadmin ändert');
    $data = json_decode((string)$pdo->query("SELECT new_data FROM audit_logs ORDER BY id DESC LIMIT 1")->fetchColumn(), true);
    $check($data === ['before' => '450', 'after' => '300'], 'Protokoll enthält Vorwert');

    // Rollenentzug wirkt sofort
    $pdo->exec('DELETE FROM user_roles WHERE user_id=5');
    $check($throws(fn() => Delay::save($fresh(), 5, '700'), DomainException::class), 'nach Rollenentzug abgelehnt');
    $check(Delay::delay($fresh()) === 300, 'Wert nach abgelehntem Versuch unverändert');
    $check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() === 2, 'genau zwei Protokolleinträge');

    // Beschädigter oder inaktiver Wert fällt auf Grundwert zurück
    $pdo->exec("UPDATE offer_settings SET setting_value='5000' WHERE setting_key='live_search_delay_ms'");
    $check(Delay::delay($fresh()) === 300, 'ungültiger gespeicherter Wert → Grundwert');
    $pdo->exec("UPDATE offer_settings SET setting_value='800', is_active=0 WHERE setting_key='live_search_delay_ms'");
    $check(Delay::delay($fresh()) === 300, 'inaktiver Wert → Grundwert');

    // Eine Abfrage je Verbindung (Memo)
    $pdo->exec("UPDATE offer_settings SET setting_value='600', is_active=1 WHERE setting_key='live_search_delay_ms'");
    $memoConn = $fresh();
    $check(Delay::delay($memoConn) === 600, 'Wert 600 gelesen');
    $pdo->exec("UPDATE offer_settings SET setting_value='700' WHERE setting_key='live_search_delay_ms'");
    $check(Delay::delay($memoConn) === 600, 'zweiter Aufruf je Verbindung ohne neue Abfrage (Memo)');
} finally {
    $admin->exec("DROP DATABASE IF EXISTS `$db`");
}
if ($failures > 0) { fwrite(STDERR, "$failures Fehler\n"); exit(1); }
echo "live_search_delay_settings_mariadb_test: OK\n";
