<?php
declare(strict_types=1);
/*
 * Frachttabellen-Generator, Vorlagen je Mandant (Nutzerauftrag 25.11.2026, Migration 543) auf der isolierten
 * lokalen MariaDB: echte Audit-Schicht (AuditedPDO), native Prepares, Produktions-sql_mode, Migration zweimal,
 * Speichern/Aktualisieren unter gleichem Namen, Mandantentrennung bei Lesen/Löschen, Fremdschlüssel.
 * Eigene Zufallsdatenbank, nur Socket, keine .env. WC_TEST_MARIADB_RUNTIME/WC_TEST_MARIADB_SOCKET für eine
 * weitere isolierte Instanz (mit Marker).
 */
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    }
});
use App\Core\{Audit, AuditedPDO};
use App\Database\MigrationRunner;
use App\Services\FreightTableTemplateStore as Templates;

function ftCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } echo "ok: $message\n"; }
$uid = posix_geteuid();
$runtime = getenv('WC_TEST_MARIADB_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;
$socket = getenv('WC_TEST_MARIADB_SOCKET') ?: $runtime.'/mysql.sock';
ftCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid
    && trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Instanz mit Marker');
$pdo = new AuditedPDO('mysql:unix_socket='.$socket.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$server = $pdo->query('SELECT @@skip_networking isolated,@@event_scheduler events')->fetch();
ftCheck((int)$server['isolated'] === 1 && $server['events'] === 'OFF', 'Instanz ohne TCP');
$pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
$db = 'weconnect_freight_table_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE app_tenants (id INT UNSIGNED PRIMARY KEY, code VARCHAR(40) NOT NULL, name VARCHAR(190) NOT NULL) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel','Wenzel'),(3,'wecombi','WeCombi')");
    Audit::ensureChangeLogStorage($pdo);
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/543_freight_table_templates.sql');
    $run = static function () use ($pdo, $migration): void { foreach (MigrationRunner::splitStatements($migration) as $sql) { if (trim($sql) !== '') { $pdo->exec($sql); } } };
    $run();
    $run();
    \App\Core\DatabaseSchema::forget($pdo);
    ftCheck(Templates::ready($pdo), 'Migration 543 zweimal ausgeführt, Tabelle vorhanden');
    $lock = (int)$pdo->query('SELECT @@SESSION.lock_wait_timeout')->fetchColumn();
    ftCheck($lock !== 5, 'lock_wait_timeout nach der Migration zurückgesetzt');

    $_SESSION['user_id'] = 7;
    $settings = ['price_basis' => 'GW', 'load_unit_code' => 'EUR', 'zones' => 8, 'zone_kind' => 'postal', 'zone_rows' => 3];
    $note = '{"time":1,"blocks":[{"id":"a","type":"paragraph","data":{"text":"Hallo {user.name} – Umlaute äöü ß"}}],"version":"2.31.6"}';
    $first = Templates::save($pdo, 1, 7, '  AT   Gewicht  ', $settings, $note);
    $second = Templates::save($pdo, 1, 7, 'DE Paletten', ['price_basis' => 'FP'] + $settings, '');
    $other = Templates::save($pdo, 3, 9, 'AT Gewicht', $settings, '');
    ftCheck($first > 0 && $second > $first && $other > $second, 'Neue Vorlagen liefern ihre eigene ID (nicht die change_logs-ID)');
    $found = Templates::find($pdo, 1, $first);
    ftCheck($found !== null && $found['name'] === 'AT Gewicht' && $found['settings'] === $settings && $found['note'] === $note, 'Name bereinigt, Einstellungen und Notiz unverändert gespeichert');
    $again = Templates::save($pdo, 1, 8, 'AT Gewicht', ['zones' => 12] + $settings, '');
    ftCheck($again === $first && Templates::find($pdo, 1, $first)['settings']['zones'] === 12, 'Gleicher Name aktualisiert die vorhandene Vorlage');
    $row = $pdo->query('SELECT created_by,updated_by FROM freight_table_templates WHERE id='.(int)$first)->fetch();
    ftCheck((int)$row['created_by'] === 7 && (int)$row['updated_by'] === 8, 'Ersteller bleibt, Bearbeiter wird nachgeführt');
    ftCheck(array_column(Templates::all($pdo, 1), 'name') === ['AT Gewicht', 'DE Paletten'] && array_column(Templates::all($pdo, 3), 'name') === ['AT Gewicht'], 'Liste je Mandant, alphabetisch');
    ftCheck(Templates::find($pdo, 3, $first) === null && Templates::find($pdo, 1, $other) === null, 'Fremde Mandantenvorlage nicht lesbar');
    ftCheck(Templates::delete($pdo, 3, $first) === false && Templates::find($pdo, 1, $first) !== null, 'Fremde Mandantenvorlage nicht löschbar');
    ftCheck(Templates::delete($pdo, 1, $second) === true && Templates::find($pdo, 1, $second) === null, 'Eigene Vorlage löschbar');
    foreach (['', str_repeat('x', 121)] as $badName) {
        try { Templates::save($pdo, 1, 7, $badName, $settings, ''); throw new LogicException('Ungültiger Name angenommen'); }
        catch (RuntimeException $expected) { ftCheck($expected->getMessage() === 'name', 'Ungültiger Name abgelehnt ('.strlen($badName).' Zeichen)'); }
    }
    try { Templates::save($pdo, 99, 7, 'Ohne Mandant', $settings, ''); throw new LogicException('Unbekannter Mandant angenommen'); }
    catch (PDOException $expected) { ftCheck(str_contains($expected->getMessage(), 'foreign key'), 'Fremdschlüssel verhindert Vorlage ohne Mandant'); }
    $logs = (int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='freight_table_templates'")->fetchColumn();
    ftCheck($logs >= 4, 'Schreibzugriffe im zentralen Änderungsprotokoll ('.$logs.')');
    echo "Frachttabellen-Vorlagen (MariaDB) bestanden.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
