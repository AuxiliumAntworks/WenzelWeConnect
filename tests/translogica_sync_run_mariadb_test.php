<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\TranslogicaSyncRunService;

function tlRunCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tlRunCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
tlRunCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tlRunCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_sync_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(120)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel'),(2,'globalmind','Global Mind'),(3,'wecombi','WeCombi')");
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2),uid_number VARCHAR(50),customer_type_code VARCHAR(30),uid_absence_reason VARCHAR(32)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,address_type VARCHAR(20),name VARCHAR(255),name_addition VARCHAR(255),street VARCHAR(255),zip VARCHAR(20),city VARCHAR(120),country_code CHAR(2)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_external_ids(id INT AUTO_INCREMENT PRIMARY KEY,source VARCHAR(30),customer_id INT UNSIGNED,customer_address_id INT UNSIGNED NULL,source_customer_number VARCHAR(100),external_address_id VARCHAR(190),is_active TINYINT) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_system_numbers(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,system_code VARCHAR(20),customer_number VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_tenant_relations(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,payment_terms_days INT UNSIGNED NULL,PRIMARY KEY(tenant_id,customer_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_tenant_discount_tiers(tenant_id INT UNSIGNED,customer_id INT UNSIGNED,sort_order SMALLINT,days INT,discount_percent DECIMAL(5,2),PRIMARY KEY(tenant_id,customer_id,sort_order)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE customer_contacts(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,first_name VARCHAR(120),last_name VARCHAR(120),email VARCHAR(190),status VARCHAR(20)) ENGINE=InnoDB");
    $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/518_translogica_sync_preview.sql');
    foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    tlRunCheck((int)$pdo->query('SELECT COUNT(*) FROM translogica_company_tenants')->fetchColumn() === 3, 'Migration 518 wiederholbar mit drei Firmenzuordnungen');

    $pdo->exec("INSERT INTO customers VALUES(7,'Muster GmbH','','Hauptstraße 1','8010','Graz','AT','ATU12345678','company',NULL)");
    $pdo->exec("INSERT INTO customer_external_ids(source,customer_id,customer_address_id,source_customer_number,external_address_id,is_active) VALUES('translogica',7,NULL,'1000','x',1)");
    $pdo->exec("INSERT INTO customer_tenant_relations VALUES(1,7,45)");

    $service = new TranslogicaSyncRunService($pdo);
    $first = $service->enqueue(42);
    $again = $service->enqueue(42);
    tlRunCheck((int)$first['id'] > 0 && (int)$again['id'] === (int)$first['id'] && $first['status'] === 'queued', 'Doppelstart verhindert');

    $row = static fn(array $o): array => $o + ['cfg_company_id' => '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96', 'tl_no' => '1000', 'address_id' => 'A1', 'match_code' => '', 'name1' => 'Muster GmbH', 'name2' => '',
        'street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz', 'country' => 'AT', 'eu' => 1, 'uid' => 'ATU12345678', 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 2, 'last_invoice' => '2026-10-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $addresses = [$row([])];
    for ($i = 1; $i <= 120; $i++) {
        $addresses[] = $row(['tl_no' => (string)(2000 + $i), 'address_id' => 'N'.$i, 'name1' => sprintf('Neu %03d „Sonderzeichen“ & Co', $i), 'uid' => 'ATU'.(30000000 + $i), 'street' => 'Neuweg '.$i]);
    }
    $addresses[] = $row(['cfg_company_id' => '392E806A-FD8A-41DE-A6BE-3809A3CE3055', 'tl_no' => '1000', 'address_id' => 'G1']);
    $fetched = 0;
    $fetch = static function () use ($addresses, &$fetched): array { $fetched++; return ['addresses' => $addresses, 'contacts' => [['address_id' => 'A1', 'first_name' => 'Eva', 'last_name' => 'Neu', 'email' => 'eva@muster.at', 'phone' => '', 'mobile' => '', 'responsible_for' => '']]]; };

    // Parallele Sperre: ein zweiter Worker während eines laufenden Workers meldet „busy“ und liest Translogica nicht.
    $other = new PDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $other->query("SELECT GET_LOCK('weconnect_translogica_sync_worker', 0)");
    tlRunCheck($service->processNext($fetch)['status'] === 'busy' && $fetched === 0, 'Sperre gegen parallele Worker');
    $other->query("SELECT RELEASE_LOCK('weconnect_translogica_sync_worker')");

    $result = $service->processNext($fetch);
    tlRunCheck($result['status'] === 'completed' && $fetched === 1 && $result['groups'] === 122, 'Lauf verarbeitet: '.json_encode($result));
    tlRunCheck($result['tenants'][1] === ['new' => 120, 'vies' => 0, 'change' => 1, 'rule' => 0, 'same' => 0, 'review' => 0] && $result['tenants'][2]['change'] === 1, 'Zusammenfassung je Mandant');
    tlRunCheck($service->processNext($fetch)['status'] === 'idle' && $fetched === 1, 'Kein weiterer Lauf ohne Auftrag');
    $run = $service->run((int)$first['id']);
    tlRunCheck($run['status'] === 'completed' && $run['finished_at'] !== null && $run['summary']['groups'] === 122, 'Laufstatus gespeichert');

    $page = $service->page((int)$first['id'], 1, '', '', 1, 50);
    tlRunCheck($page['total'] === 121 && $page['pages'] === 3 && count($page['rows']) === 50 && $page['counts']['new'] === 120, 'Seite 1');
    tlRunCheck($page['rows'][0]['payload']['name'] === 'Muster GmbH' && $page['rows'][0]['category'] === 'change'
        && $page['rows'][0]['payload']['differences']['payment_days'] === ['wc' => '45', 'tl' => '30']
        && count($page['rows'][0]['payload']['missing_contacts']) === 1, 'Ergebniszeile mit Abweichungen und fehlendem Kontakt');
    // Detailansicht (19.11.2026): vollständige TL-Daten und WeConnect-Stand werden mit gespeichert.
    $details = $page['rows'][0]['payload']['details'] ?? [];
    tlRunCheck(($details['tl'][0]['role'] ?? '') === 'main' && $details['tl'][0]['contacts'][0]['email'] === 'eva@muster.at' && $details['tl'][0]['pay_title'] === '30 Tage netto'
        && $details['wc']['id'] === 7 && $details['wc']['payment_days'] === '45' && $details['wc']['tl_numbers'] === ['1000'] && $details['wc']['contacts'] === [], 'Detaildaten gespeichert: '.json_encode($details));
    // Kontakte mit Position/Telefon/Mobil, sobald die Spalten vorhanden sind (ohne sie: leere Werte, siehe oben).
    $pdo->exec("ALTER TABLE customer_contacts ADD COLUMN position VARCHAR(150) NULL, ADD COLUMN phone VARCHAR(80) NULL, ADD COLUMN mobile VARCHAR(80) NULL");
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,status,position,phone,mobile) VALUES(7,'Max','Muster','max@muster.at','active','Einkauf','+43 316 123','+43 664 1')");
    $wcContacts = (new App\Services\TranslogicaSyncWeConnectData($pdo))->load()['contacts'][7] ?? [];
    tlRunCheck(count($wcContacts) === 1 && $wcContacts[0]['position'] === 'Einkauf' && $wcContacts[0]['phone'] === '+43 316 123' && $wcContacts[0]['mobile'] === '+43 664 1', 'WeConnect-Kontakte mit Position/Telefon/Mobil');
    tlRunCheck(!isset($wcContacts[0]['phone_2']) && !isset($wcContacts[0]['is_cmr_contact']) && !isset($wcContacts[0]['customer_address_id']), 'Vor Migration 521: Zusatzfelder leer');
    // Zusatzfelder nach Migration 521 (Nutzerentscheidung 19.11.2026): echte Migrationsdatei auf die Testtabelle.
    $pdo->exec("ALTER TABLE customer_contacts ADD COLUMN customer_address_id INT UNSIGNED NULL, ADD COLUMN salutation VARCHAR(20) NOT NULL DEFAULT '', ADD COLUMN title VARCHAR(50) NULL, ADD COLUMN department VARCHAR(150) NULL, ADD COLUMN is_primary TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN is_invoice_contact TINYINT(1) NOT NULL DEFAULT 0");
    foreach (array_filter(array_map('trim', explode(';', (string)preg_replace('/^--.*$/m', '', (string)file_get_contents(__DIR__.'/../_database/migrations/521_customer_contact_additional_fields.sql'))))) as $statement) $pdo->exec($statement);
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("UPDATE customer_contacts SET customer_address_id=55, salutation='herr', department='Dispo', phone_2='+43 316 999', language_code='de', is_invoice_contact=1, is_cmr_contact=1");
    $wcContacts = (new App\Services\TranslogicaSyncWeConnectData($pdo))->load()['contacts'][7] ?? [];
    tlRunCheck(($wcContacts[0]['customer_address_id'] ?? 0) === 55 && $wcContacts[0]['salutation'] === 'herr' && $wcContacts[0]['department'] === 'Dispo' && $wcContacts[0]['phone_2'] === '+43 316 999'
        && $wcContacts[0]['language_code'] === 'de' && $wcContacts[0]['is_invoice_contact'] === 1 && $wcContacts[0]['is_cmr_contact'] === 1 && !isset($wcContacts[0]['is_dunning_contact']), 'WeConnect-Kontakte mit Zusatzfeldern nach Migration 521: '.json_encode($wcContacts));
    $pdo->exec('DELETE FROM customer_contacts');
    // GM-5 (28.11.2026, Nutzerentscheidung): alte TL-Systemnummern (customer_system_numbers) werden im Abgleich nicht mehr zugeordnet.
    $pdo->exec("INSERT INTO customer_system_numbers(customer_id,system_code,customer_number) VALUES(7,'TL','998877')");
    $loaded = (new App\Services\TranslogicaSyncWeConnectData($pdo))->load();
    tlRunCheck(!isset($loaded['by_tl_no']['998877']) && !in_array('998877', $loaded['tl_no_by_customer'][7] ?? [], true), 'Alte TL-Systemnummer wird nicht mehr zugeordnet');
    foreach ($loaded['by_tl_no_tenant'] as $numbers) tlRunCheck(!isset($numbers['998877']), 'Alte TL-Systemnummer keinem Mandanten zugeordnet');
    $pdo->exec("DELETE FROM customer_system_numbers WHERE customer_number='998877'");
    $last = $service->page((int)$first['id'], 1, 'new', '', 99, 50);
    tlRunCheck($last['page'] === 3 && count($last['rows']) === 20 && $last['total'] === 120, 'Kategorie und Seitenbegrenzung');
    $search = $service->page((int)$first['id'], 1, '', 'neu 007', 1, 25);
    tlRunCheck($search['total'] === 1 && $search['rows'][0]['tl_customer_no'] === '2007', 'Suche');
    $wild = $service->page((int)$first['id'], 1, '', '%', 1, 25);
    tlRunCheck($wild['total'] === 0, 'Platzhalter in der Suche werden maskiert');
    tlRunCheck($service->page((int)$first['id'], 3, '', '', 1, 25)['total'] === 0, 'Mandant ohne Ergebnis');
    tlRunCheck($service->page((int)$first['id'], 1, '', '', 1, 999)['per_page'] === 50, 'Ungültige Seitengröße');
    // „Alle“ ohne „Unverändert“ (Nutzerentscheidung 21.11.2026); Kategorie „Unverändert“ zeigt sie weiter.
    $pdo->exec("UPDATE translogica_sync_run_rows SET category='same' WHERE run_id=".(int)$first['id']." AND tenant_id=1 AND tl_customer_no IN ('2007','2008')");
    $allPage = $service->page((int)$first['id'], 1, '', '', 1, 200);
    tlRunCheck($allPage['all'] === 119 && $allPage['total'] === 119 && $allPage['counts']['same'] === 2 && !in_array('same', array_column($allPage['rows'], 'category'), true), 'Alle ohne Unverändert: '.json_encode([$allPage['all'], $allPage['total'], $allPage['counts']]));
    $samePage = $service->page((int)$first['id'], 1, 'same', '', 1, 50);
    tlRunCheck($samePage['total'] === 2 && array_column($samePage['rows'], 'tl_customer_no') === ['2007', '2008'] && $samePage['all'] === 119, 'Kategorie Unverändert abrufbar');
    tlRunCheck($service->page((int)$first['id'], 1, '', 'neu 007', 1, 25)['total'] === 0 && $service->page((int)$first['id'], 1, 'same', 'neu 007', 1, 25)['total'] === 1, 'Suche findet Unveränderte nur unter Unverändert');

    // Fehlschlag: Lauf wird als fehlgeschlagen markiert, Sperre wird freigegeben.
    $failed = $service->enqueue(42);
    try { $service->processNext(static fn(): array => throw new RuntimeException('TL nicht erreichbar')); throw new LogicException('Fehler erwartet'); } catch (RuntimeException $e) { tlRunCheck($e->getMessage() === 'TL nicht erreichbar', 'Fehler weitergegeben'); }
    $failedRun = $service->run((int)$failed['id']);
    tlRunCheck($failedRun['status'] === 'failed' && str_contains((string)$failedRun['error_text'], 'nicht erreichbar'), 'Fehlgeschlagener Lauf gespeichert');
    tlRunCheck((int)$other->query("SELECT GET_LOCK('weconnect_translogica_sync_worker', 0)")->fetchColumn() === 1, 'Sperre nach Fehler freigegeben');
    $other->query("SELECT RELEASE_LOCK('weconnect_translogica_sync_worker')");

    // Hängender Lauf wird nach 30 Minuten abgebrochen.
    $stale = $service->enqueue(42);
    $pdo->prepare("UPDATE translogica_sync_runs SET status='running', started_at=NOW() - INTERVAL 2 HOUR, heartbeat_at=NOW() - INTERVAL 2 HOUR WHERE id=?")->execute([(int)$stale['id']]);
    tlRunCheck($service->processNext($fetch)['status'] === 'idle' && $service->run((int)$stale['id'])['status'] === 'failed', 'Hängender Lauf abgebrochen');

    // Aufräumen: nur die letzten fünf abgeschlossenen Läufe bleiben samt Zeilen.
    for ($i = 0; $i < 6; $i++) { $service->enqueue(42); $service->processNext($fetch); }
    tlRunCheck((int)$pdo->query("SELECT COUNT(*) FROM translogica_sync_runs WHERE status='completed'")->fetchColumn() === 5, 'Fünf abgeschlossene Läufe behalten');
    tlRunCheck((int)$pdo->query('SELECT COUNT(DISTINCT run_id) FROM translogica_sync_run_rows')->fetchColumn() === 5, 'Ergebniszeilen alter Läufe gelöscht');
    tlRunCheck($service->overview()['completed']['status'] === 'completed', 'Übersicht');
    echo "Translogica-Testlauf (MariaDB): Warteschlange, Sperre, Speicherung, Seiten, Suche, Fehler, Abbruch und Aufräumen geprüft.\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
