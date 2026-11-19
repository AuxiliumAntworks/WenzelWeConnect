<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\TranslogicaSyncReportService;
use App\Services\TranslogicaSyncRunService;

function tlRepCheck(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, $message."\n"); exit(1); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tlRepCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
tlRepCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$database = 'weconnect_tl_report_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    foreach ([
        "CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(120)) ENGINE=InnoDB",
        "INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind'),(3,'wecombi','WeCombi')",
        "CREATE TABLE users(id INT UNSIGNED PRIMARY KEY, name VARCHAR(120), email VARCHAR(190), status VARCHAR(20)) ENGINE=InnoDB",
        "CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(80)) ENGINE=InnoDB",
        "CREATE TABLE user_roles(user_id INT UNSIGNED, role_id INT UNSIGNED, PRIMARY KEY(user_id, role_id)) ENGINE=InnoDB",
        "INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales','Kundenbetreuer')",
        "INSERT INTO users VALUES(5,'Admin A','admin.a@example.test','active'),(6,'Admin B','Admin.B@example.test','active'),(7,'Ehemalig','alt@example.test','inactive'),(8,'Vertrieb','vertrieb@example.test','active')",
        "INSERT INTO user_roles VALUES(5,1),(6,1),(7,1),(8,2)",
        "CREATE TABLE offer_settings(id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(120) UNIQUE, setting_value LONGTEXT, setting_type VARCHAR(20), label VARCHAR(255), description TEXT, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB",
        "CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2),uid_number VARCHAR(50),customer_type_code VARCHAR(30),uid_absence_reason VARCHAR(32)) ENGINE=InnoDB",
        "CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,address_type VARCHAR(20),name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2)) ENGINE=InnoDB",
        "CREATE TABLE customer_external_ids(id INT AUTO_INCREMENT PRIMARY KEY,source VARCHAR(30),customer_id INT UNSIGNED,customer_address_id INT UNSIGNED NULL,source_customer_number VARCHAR(100),external_address_id VARCHAR(190),is_active TINYINT) ENGINE=InnoDB",
        "CREATE TABLE customer_system_numbers(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,system_code VARCHAR(20),customer_number VARCHAR(100)) ENGINE=InnoDB",
        "CREATE TABLE customer_contacts(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,first_name VARCHAR(120),last_name VARCHAR(120),email VARCHAR(190),status VARCHAR(20)) ENGINE=InnoDB",
    ] as $sql) { $pdo->exec($sql); }
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/518_translogica_sync_preview.sql')) as $sql) { $pdo->exec($sql); }

    $row = static fn(array $o): array => $o + ['cfg_company_id' => '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96', 'tl_no' => '1000', 'address_id' => 'A1', 'match_code' => '', 'name1' => 'Prüf <GmbH>', 'name2' => '',
        'street' => 'Weg 1', 'zip' => '8010', 'city' => 'Graz', 'country' => 'AT', 'eu' => 1, 'uid' => 'ATU12345678', 'allocation_type' => 0, 'fibu_locked' => 1,
        'invoices' => 2, 'last_invoice' => '2026-10-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $withCase = static fn(): array => ['addresses' => [$row([]), $row(['address_id' => 'A2'])], 'contacts' => []];
    $withoutCase = static fn(): array => ['addresses' => [$row(['fibu_locked' => 0])], 'contacts' => []];

    $runs = new TranslogicaSyncRunService($pdo);
    $report = new TranslogicaSyncReportService($pdo);
    $sent = [];
    $send = static function (string $to, string $subject, string $html, array $sender) use (&$sent): bool { $sent[] = compact('to', 'subject', 'html'); return true; };

    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-17 08:00'), $send)['status'] === 'not_due', 'Dienstag nicht fällig');
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-16 06:59'), $send)['status'] === 'not_due', 'Montag vor 7:00 nicht fällig');
    // Montag 7:05: frischer Testlauf wird eingereiht, dann abgewartet.
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-16 07:05'), $send)['status'] === 'run_queued', 'Testlauf wird für den Report eingereiht');
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-16 07:06'), $send)['status'] === 'waiting_for_run', 'Wartet auf Testlauf');
    $runs->processNext($withCase);
    $pdo->exec("UPDATE translogica_sync_runs SET finished_at = '2026-11-16 07:07:00' WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
    // Ohne Absender: nicht versendet, Woche abgeschlossen, kein erneuter Versuch.
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-16 07:08'), $send)['status'] === 'no_sender' && $sent === [], 'Ohne Absender kein Versand');
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-16 07:09'), $send)['status'] === 'done', 'Woche abgeschlossen');

    // Absender festlegen: nur Sysadmins; 0 entfernt den Absender.
    try { $report->saveSender(8, 0); throw new LogicException('Nicht-Sysadmin darf nicht speichern'); } catch (RuntimeException $e) { tlRepCheck(str_contains($e->getMessage(), 'Sysadmins'), 'Rechteprüfung'); }
    $report->saveSender(5, 0);
    tlRepCheck($report->config()['user_id'] === 0, 'Absender entfernt');
    $pdo->exec("UPDATE offer_settings SET setting_value = '{\"user_id\":5,\"mailbox_id\":9}' WHERE setting_key = 'translogica_report_sender'");

    // Nächste Woche: neuer Lauf, Versand an aktive Sysadmins, genau einmal.
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-23 07:00'), $send)['status'] === 'run_queued', 'Neuer Lauf in KW 48');
    $runs->processNext($withCase);
    $pdo->exec("UPDATE translogica_sync_runs SET finished_at = '2026-11-23 07:01:00' WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
    $state = $report->runIfDue($runs, new DateTimeImmutable('2026-11-23 07:02'), $send);
    tlRepCheck($state['status'] === 'sent' && count($sent) === 1, 'Versendet: '.json_encode($state));
    tlRepCheck($sent[0]['to'] === 'admin.a@example.test,admin.b@example.test', 'Empfänger: nur aktive Sysadmins: '.$sent[0]['to']);
    tlRepCheck(str_contains($sent[0]['subject'], '1 Prüffall') && str_contains($sent[0]['subject'], 'KW 48'), 'Betreff: '.$sent[0]['subject']);
    tlRepCheck(str_contains($sent[0]['html'], 'Prüf &lt;GmbH&gt;') && str_contains($sent[0]['html'], 'Prüffälle in WeConnect öffnen') && str_contains($sent[0]['html'], '/system/settings/translogica-sync?category=review'), 'Inhalt escaped, mit Button-Link');
    tlRepCheck(str_contains($sent[0]['html'], 'Keine eindeutige Hauptadresse'), 'Grund im Report');
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-11-23 08:00'), $send)['status'] === 'done' && count($sent) === 1, 'Kein Doppelversand');

    // Fehler: drei Versuche, danach endgültig.
    $fail = static fn(): bool => false;
    $runs->enqueue(5); $runs->processNext($withCase);
    $pdo->exec("UPDATE translogica_sync_runs SET finished_at = '2026-11-30 07:01:00' WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
    $statuses = [];
    foreach (['07:02', '07:03', '07:04', '07:05'] as $time) { $statuses[] = $report->runIfDue($runs, new DateTimeImmutable('2026-11-30 '.$time), $fail)['status']; }
    tlRepCheck($statuses === ['failed', 'failed', 'failed_final', 'done'], 'Wiederholungen: '.json_encode($statuses));

    // Absender kein Sysadmin mehr → Fehler; keine Prüffälle → nicht versendet.
    $pdo->exec("DELETE FROM user_roles WHERE user_id = 5");
    $runs->enqueue(5); $runs->processNext($withCase);
    $pdo->exec("UPDATE translogica_sync_runs SET finished_at = '2026-12-07 07:01:00' WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
    $state = $report->runIfDue($runs, new DateTimeImmutable('2026-12-07 07:02'), $send);
    tlRepCheck($state['status'] === 'failed' && str_contains($state['message'], 'kein aktiver Sysadmin'), 'Entzogener Sysadmin versendet nicht');
    $runs->enqueue(6); $runs->processNext($withoutCase);
    $pdo->exec("UPDATE translogica_sync_runs SET finished_at = '2026-12-14 07:01:00' WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-12-14 07:02'), $send)['status'] === 'no_cases' && count($sent) === 1, 'Keine Prüffälle, kein Versand');
    // Fehlgeschlagener Testlauf am Montag: Report für diese Woche entfällt mit Status.
    $failedRun = $runs->enqueue(6);
    try { $runs->processNext(static fn(): array => throw new RuntimeException('TL weg')); } catch (RuntimeException) {}
    $pdo->prepare("UPDATE translogica_sync_runs SET created_at = '2026-12-21 07:00:30' WHERE id = ?")->execute([(int)$failedRun['id']]);
    tlRepCheck($report->runIfDue($runs, new DateTimeImmutable('2026-12-21 07:02'), $send)['status'] === 'failed_final', 'Fehlgeschlagener Testlauf beendet die Woche');
    echo "Translogica-Wochenreport (MariaDB): Fälligkeit, frischer Testlauf, Absender/Rechte, Empfänger, Inhalt, kein Doppelversand, Wiederholungen und Fehlerfälle geprüft.\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
