<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Translogica-Import Paket B/C (Nutzerentscheidungen 19.11.2026): Trockenlauf, Stufen „Unstrittig“/„Neu“, Entscheidungen
// je Datensatz, Zeilenprotokoll und Rücknahme gegen eine isolierte MariaDB mit produktiver Tabellenstruktur.
use App\Services\TranslogicaImportService;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
function tiCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tiCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
tiCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tiCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_import_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY, name VARCHAR(120), email VARCHAR(190), status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY, code VARCHAR(40), name VARCHAR(80)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_roles(user_id INT UNSIGNED, role_id INT UNSIGNED, PRIMARY KEY(user_id, role_id)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY, code VARCHAR(80)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE role_permissions(role_id INT UNSIGNED, permission_id INT UNSIGNED) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED, tenant_id INT UNSIGNED, status VARCHAR(20)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE offers(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NULL, customer_address_id INT UNSIGNED NULL, customer_contact_id INT UNSIGNED NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    App\Services\VatCheckSchemaService::ensure($pdo);
    foreach (['518_translogica_sync_preview.sql', '520_translogica_vies_queue.sql', '527_translogica_import_foundation.sql', '529_translogica_contact_differences.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    App\Core\DatabaseSchema::forget($pdo);

    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout(id,enabled) VALUES(1,1)");
    $pdo->exec("INSERT INTO users VALUES(42,'Sys','sys@example.test','active'),(43,'Alt','alt@example.test','disabled'),(44,'Normal','n@example.test','active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales','Vertrieb')");
    $pdo->exec("INSERT INTO user_roles VALUES(42,1),(43,1),(44,2)");
    $pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,created_at,updated_at) VALUES('customer_number_next','15852','number','Nächste Kundennummer',NOW(),NOW()),('customer_number_format','K{number:5}','text','Format',NOW(),NOW())");
    // Bestand: Unternehmen 7 (TL 210414, Mandant 1) mit Schreibweise, Matchcode und Zahlungsziel aus TL → „Unstrittig“.
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,created_at,updated_at) VALUES(7,'K00007','ACS Chem GmbH','ACS Chem GmbH','Erwin Schrödinger Str 9','2100','Korneuburg','AT','ATU77986468','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'A-210414',7,'210414',1,NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,revision) VALUES(1,7,30,1)");
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,phone,status,created_at,updated_at) VALUES(7,'Eva','Muster','eva@acs.test','+43 1 234','active',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES
        ('ATU77986468','translogica',1,1,'ACS CHEM GMBH','Erwin Schrödinger-Straße 9\nAT-2100 Korneuburg',NOW()),
        ('ATU30000001','translogica',1,1,'NEU EINS GMBH','Neuweg 1\nAT-1010 Wien',NOW())");

    $row = static fn(array $o): array => $o + ['cfg_company_id' => WZ, 'tl_no' => '210414', 'address_id' => 'A-210414', 'match_code' => 'ACS CHEM KORNEUBURG', 'name1' => 'ACS Chem GmbH', 'name2' => '',
        'street' => 'Erwin Schrödinger Str 9', 'zip' => '2100', 'city' => 'Korneuburg', 'country' => 'AT', 'eu' => 1, 'uid' => 'ATU77986468', 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 50, 'last_invoice' => '2026-11-19', 'pay_title' => '15 Tage netto', 'pay_net_days' => 15, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $addresses = [
        $row([]),
        // Neu 1: VIES gleich, mit Niederlassung (FiBu gesperrt) und weiterer TL-Nummer derselben UID (wird Niederlassung).
        $row(['tl_no' => '300001', 'address_id' => 'N1', 'match_code' => 'NEU1', 'name1' => 'Neu Eins GmbH', 'street' => 'Neuweg 1', 'zip' => '1010', 'city' => 'Wien', 'uid' => 'ATU30000001', 'invoices' => 9,
            'pay_title' => '30 Tage netto, 10 Tage 2 %', 'pay_net_days' => 30, 'pay_d1_days' => 10, 'pay_d1_rate' => 2]),
        $row(['tl_no' => '300001', 'address_id' => 'N1B', 'match_code' => 'NEU1 GRAZ', 'name1' => 'Neu Eins GmbH', 'name2' => 'Lager Graz', 'street' => 'Lagerweg 5', 'zip' => '8010', 'city' => 'Graz', 'uid' => 'ATU30000001', 'fibu_locked' => 1, 'invoices' => 2,
            'pay_title' => '30 Tage netto, 10 Tage 2 %', 'pay_net_days' => 30, 'pay_d1_days' => 10, 'pay_d1_rate' => 2]),
        $row(['tl_no' => '300009', 'address_id' => 'N9', 'match_code' => 'NEU1 LINZ', 'name1' => 'Neu Eins GmbH', 'street' => 'Hafenstraße 3', 'zip' => '4020', 'city' => 'Linz', 'uid' => 'ATU30000001', 'invoices' => 1]),
        // Neu 2: Privatperson ohne UID (Drittland-unabhängig), keine VIES-Adresse; Skontofrist = Netto-Ziel (wie TL 210565).
        $row(['tl_no' => '300002', 'address_id' => 'N2', 'match_code' => 'PRIVAT', 'name1' => 'Zora Privat', 'street' => 'Gasse 2', 'zip' => '5020', 'city' => 'Salzburg', 'uid' => '', 'allocation_type' => 2, 'invoices' => 1,
            'pay_title' => '14 Tage 3% Skonto', 'pay_net_days' => 14, 'pay_d1_days' => 14, 'pay_d1_rate' => 3]),
        // Prüffall: UID fehlt (EU, keine Privatperson).
        $row(['tl_no' => '300003', 'address_id' => 'N3', 'match_code' => 'OHNEUID', 'name1' => 'Ohne UID GmbH', 'street' => 'Weg 3', 'zip' => '6020', 'city' => 'Innsbruck', 'uid' => '', 'invoices' => 4]),
        // Mandant 2 (Global Mind): gleiche UID wie Neu 1 → nach dem Import in Mandant 1 nur ergänzen.
        $row(['cfg_company_id' => GM, 'tl_no' => '300001', 'address_id' => 'N1', 'match_code' => 'NEU1', 'name1' => 'Neu Eins GmbH', 'street' => 'Neuweg 1', 'zip' => '1010', 'city' => 'Wien', 'uid' => 'ATU30000001', 'invoices' => 3,
            'pay_title' => '45 Tage netto', 'pay_net_days' => 45]),
    ];
    $contacts = [
        ['address_id' => 'A-210414', 'first_name' => 'Eva', 'last_name' => 'Muster', 'email' => 'eva@acs.test', 'phone' => '+43 1 999', 'mobile' => '', 'responsible_for' => 'Buchhaltung'],
        ['address_id' => 'A-210414', 'first_name' => 'Max', 'last_name' => 'Neu', 'email' => 'max@acs.test', 'phone' => '', 'mobile' => '', 'responsible_for' => ''],
        ['address_id' => 'N1', 'first_name' => 'Nina', 'last_name' => 'Eins', 'email' => 'nina@neu1.test', 'phone' => '+43 1 111', 'mobile' => '', 'responsible_for' => ''],
        ['address_id' => 'N1B', 'first_name' => 'Gerd', 'last_name' => 'Graz', 'email' => '', 'phone' => '', 'mobile' => '', 'responsible_for' => ''],
        ['address_id' => 'N1B', 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '+43 316 1', 'mobile' => '', 'responsible_for' => ''],
    ];
    $fetch = static fn(): array => ['addresses' => $addresses, 'contacts' => $contacts];
    $events = [];
    $audit = static function (string $event, int $user, string $type, string $id, array $data) use (&$events): void { $events[] = $event; };
    // Schreibweg ausdrücklich eingeschaltet: im Betrieb abgeschaltet (Adresspool, Entscheidung 18 vom 21.11.2026).
    $service = new TranslogicaImportService($pdo, true);
    tiCheck($service->ready(), 'Migration 527 vorhanden');
    $count = static fn(string $table): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
    $snapshot = static fn(): array => array_map($count, ['customers' => 'customers', 'customer_addresses' => 'customer_addresses', 'customer_contacts' => 'customer_contacts', 'customer_external_ids' => 'customer_external_ids', 'customer_tenant_relations' => 'customer_tenant_relations', 'customer_tenant_discount_tiers' => 'customer_tenant_discount_tiers']);

    // 1. Warteschlange (Nutzerentscheidung 20.11.2026): beliebig viele Läufe, auch je Mandant mehrere; Eingaben geprüft.
    $dry = $service->enqueue('dry', 'new', 1, null, 42);
    $dry2 = $service->enqueue('dry', 'rule', 1, null, 42);
    $dry3 = $service->enqueue('dry', 'new', 2, null, 42);
    $open = $service->openRuns();
    tiCheck($open['count'] === 3 && $open['first_id'] === (int)$dry['id'] && array_keys($open['tenants']) === [1, 2], 'Mehrere Läufe eingereiht: '.json_encode($open));
    tiCheck($service->openBefore((int)$dry3['id']) === 2 && $service->openBefore((int)$dry['id']) === 0, 'Position in der Warteschlange');
    try { $service->enqueue('dry', 'x', 1, null, 42); tiCheck(false, 'Unbekannte Stufe'); } catch (RuntimeException $e) { tiCheck(str_contains($e->getMessage(), 'Stufe'), 'Unbekannte Stufe abgewiesen'); }

    // 2. Trockenlauf „Neu“: gleiche Zahlen, nichts gespeichert (auch keine Kundennummer verbraucht).
    $before = $snapshot();
    $result = $service->processNext($fetch, $audit);
    tiCheck($result['status'] === 'completed', 'Trockenlauf abgeschlossen: '.json_encode($result));
    $dryRun = $service->run((int)$dry['id']);
    tiCheck($snapshot() === $before && $count('translogica_import_log') === 0 && $events === [], 'Trockenlauf speichert nichts: '.json_encode([$snapshot(), $before, $count('translogica_import_log'), $events]));
    tiCheck((string)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='customer_number_next'")->fetchColumn() === '15852', 'Trockenlauf verbraucht keine Kundennummer');
    $dryItems = array_column($dryRun['summary']['items'], null, 'tl_no');
    tiCheck(($dryItems['300001']['status'] ?? '') === 'planned' && ($dryItems['300009']['status'] ?? '') === 'planned' && ($dryItems['300002']['status'] ?? '') === 'planned' && !isset($dryItems['300003']) && !isset($dryItems['210414']),
        'Trockenlauf plant Neu 1 (+ weitere TL-Nr.) und Neu 2, kein Prüffall, kein „Unstrittig“: '.json_encode(array_map(static fn($i) => $i['status'].' '.$i['message'], $dryItems)));
    tiCheck($dryRun['summary']['counts']['customers_created'] === 2, 'Trockenlauf: 2 Unternehmen geplant');
    // Die weiteren eingereihten Läufe folgen nacheinander in Anlagereihenfolge, je Worker-Aufruf einer.
    $next = $service->processNext($fetch, $audit);
    tiCheck(($next['run_id'] ?? 0) === (int)$dry2['id'] && $service->run((int)$dry3['id'])['status'] === 'queued', 'Zweiter Lauf als nächster, dritter wartet');
    $next = $service->processNext($fetch, $audit);
    tiCheck(($next['run_id'] ?? 0) === (int)$dry3['id'] && $service->openRuns()['count'] === 0 && $snapshot() === $before, 'Dritter Lauf (Mandant 2) danach, nichts gespeichert');
    tiCheck($service->processNext($fetch, $audit)['status'] === 'idle', 'Warteschlange leer');

    // 3. Inaktiver Sysadmin: Lauf scheitert ohne Schreibzugriff.
    $blocked = $service->enqueue('import', 'new', 1, null, 43);
    try { $service->processNext($fetch, $audit); tiCheck(false, 'Inaktiver Sysadmin'); } catch (RuntimeException $e) { tiCheck(str_contains($e->getMessage(), 'kein aktiver Sysadmin'), 'Inaktiver Sysadmin abgewiesen'); }
    tiCheck($service->run((int)$blocked['id'])['status'] === 'failed' && $snapshot() === $before, 'Abgewiesener Lauf schreibt nichts');

    // 4. Import „Neu“ mit Anzahl 1: das erste Unternehmen (alphabetisch) samt weiterer TL-Nummer derselben UID.
    $first = $service->enqueue('import', 'new', 1, 1, 42);
    $service->processNext($fetch, $audit);
    $run1 = $service->run((int)$first['id']);
    tiCheck($run1['status'] === 'completed' && $run1['summary']['counts']['customers_created'] === 1, 'Anzahl 1: ein Unternehmen: '.json_encode($run1['summary']['counts']));
    $neu = $pdo->query("SELECT * FROM customers WHERE uid_number='ATU30000001'")->fetch();
    tiCheck($neu && $neu['main_customer_number'] === 'K15852' && $neu['name'] === 'Neu Eins GmbH' && $neu['source'] === 'import' && $neu['customer_type_code'] === 'company'
        && (int)$neu['is_billing'] === 1 && $neu['tl_match_code'] === 'NEU1' && $neu['default_sales_contact_id'] === null, 'Neues Unternehmen mit WeConnect-Nummer, Kundenart, Rechnungsadresse, Matchcode, ohne Kundenbetreuer: '.json_encode($neu));
    $neuId = (int)$neu['id'];
    $branches = $pdo->query('SELECT name,name_addition,city,is_billing,tl_match_code,address_type FROM customer_addresses WHERE customer_id='.$neuId.' ORDER BY city')->fetchAll();
    tiCheck(count($branches) === 2 && $branches[0]['city'] === 'Graz' && (int)$branches[0]['is_billing'] === 0 && $branches[0]['name_addition'] === 'Lager Graz'
        && $branches[1]['city'] === 'Linz' && (int)$branches[1]['is_billing'] === 1 && $branches[1]['address_type'] === 'branch', 'Niederlassungen: Graz (FiBu gesperrt), Linz (weitere TL-Nr., Rechnungsadresse): '.json_encode($branches));
    $ext = $pdo->query('SELECT tenant_id, source_customer_number, external_address_id, customer_address_id FROM customer_external_ids WHERE customer_id='.$neuId.' ORDER BY id')->fetchAll();
    tiCheck(count($ext) === 3 && $ext[0]['source_customer_number'] === '300001' && $ext[0]['customer_address_id'] === null && (int)$ext[0]['tenant_id'] === 1
        && $ext[1]['source_customer_number'] === null && $ext[1]['external_address_id'] === 'N1B'
        && $ext[2]['source_customer_number'] === '300009' && $ext[2]['customer_address_id'] !== null, 'TL-Nummern je Mandant: Haupt, Verknüpfung Graz ohne Nummer, 300009 an Linz: '.json_encode($ext));
    $pay = (new App\Tenancy\TenantCustomerPaymentTerms($pdo))->read(1, $neuId);
    tiCheck($pay['payment_terms_days'] === 30 && $pay['tiers'] === [['days' => 10, 'discount_percent' => 2.0]], 'Zahlungsziel/Skonto Mandant 1: '.json_encode($pay));
    $contactRows = $pdo->query('SELECT first_name,last_name,email,phone,customer_address_id,is_function_mailbox,function_label FROM customer_contacts WHERE customer_id='.$neuId.' ORDER BY id')->fetchAll();
    tiCheck(count($contactRows) === 2 && $contactRows[0]['email'] === 'nina@neu1.test' && $contactRows[0]['customer_address_id'] === null && $contactRows[1]['last_name'] === 'Graz' && $contactRows[1]['customer_address_id'] !== null,
        'Kontakte: Nina (Hauptadresse), Gerd (Niederlassung Graz), Kontakt ohne Name/E-Mail nicht: '.json_encode($contactRows));
    tiCheck((int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_relations WHERE customer_id='.$neuId)->fetchColumn() === 1, 'Beziehungszeile Mandant 1');
    tiCheck(in_array('customer.created', $events, true) && (int)$pdo->query("SELECT COUNT(*) FROM customer_master_audit WHERE customer_id=".$neuId." AND action='create'")->fetchColumn() >= 5, 'Anlage protokolliert (Audit-Log, Stammdatenprotokoll)');

    // 5. Wiederholung ist idempotent: dieselbe Stufe legt nichts doppelt an (frischer Vergleich findet die TL-Nummer).
    $again = $service->enqueue('import', 'new', 1, 1, 42);
    $service->processNext($fetch, $audit);
    $runAgain = $service->run((int)$again['id']);
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customers WHERE uid_number='ATU30000001'")->fetchColumn() === 1, 'Kein Duplikat bei Wiederholung');
    tiCheck(($runAgain['summary']['counts']['customers_created'] ?? 0) === 1 && (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE name='Zora Privat'")->fetchColumn() === 1, 'Nächstes Unternehmen (Privatperson) folgt');
    $privat = $pdo->query("SELECT customer_type_code, uid_absence_reason, uid_number FROM customers WHERE name='Zora Privat'")->fetch();
    tiCheck($privat['customer_type_code'] === 'private_person' && $privat['uid_absence_reason'] === 'private_person' && $privat['uid_number'] === null, 'Privatperson: Kundenart und UID-Grund');
    // Skontofrist am Netto-Ziel wird übernommen und als interne Notiz vermerkt (Nutzerentscheidung 20.11.2026), ohne Doppelung.
    $privatId = (int)$pdo->query("SELECT id FROM customers WHERE name='Zora Privat'")->fetchColumn();
    $privatPay = (new App\Tenancy\TenantCustomerPaymentTerms($pdo))->read(1, $privatId);
    tiCheck($privatPay['payment_terms_days'] === 14 && $privatPay['tiers'] === [['days' => 14, 'discount_percent' => 3.0]], 'Skonto trotz Frist = Netto übernommen: '.json_encode($privatPay).json_encode($runAgain['summary']['items'] ?? []));
    $privatNote = (string)$pdo->query('SELECT internal_note FROM customers WHERE id='.$privatId)->fetchColumn();
    tiCheck($privatNote === 'Translogica-Import '.date('d.m.Y').' (Wenzel): Skonto 14 Tage 3 % liegt nicht vor dem Netto-Zahlungsziel 14 Tage – bitte in Translogica und WeConnect prüfen.', 'Interne Notiz: '.$privatNote);
    $privatItem = array_values(array_filter($runAgain['summary']['items'], static fn(array $i): bool => $i['tl_no'] === '300002'))[0] ?? [];
    tiCheck($privatItem['status'] === 'written' && str_contains(implode(' ', $privatItem['notes']), 'als interne Notiz vermerkt'), 'Hinweis im Ergebnis: '.json_encode($privatItem));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM translogica_import_log WHERE customer_id=".$privatId." AND table_name='customers' AND action='update'")->fetchColumn() === 1, 'Notiz im Importprotokoll (Rücknahme)');

    // 6. Prüffall: erst nach „Freigeben“ importierbar; „Ausschließen“ verhindert Sofortimport.
    $single = $service->enqueue('import', 'single', 1, null, 42, '300003');
    $service->processNext($fetch, $audit);
    tiCheck(str_contains((string)($service->run((int)$single['id'])['summary']['items'][0]['message'] ?? ''), 'importierbar'), 'Prüffall ohne Freigabe nicht importiert');
    $service->decide(1, '300003', 'release', null, 42);
    $single = $service->enqueue('import', 'single', 1, null, 42, '300003');
    $service->processNext($fetch, $audit);
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customers WHERE name='Ohne UID GmbH'")->fetchColumn() === 1, 'Freigegebener Prüffall importiert');
    $service->decide(1, '210414', 'exclude', null, 42);
    $single = $service->enqueue('import', 'single', 1, null, 42, '210414');
    $service->processNext($fetch, $audit);
    tiCheck(($service->run((int)$single['id'])['summary']['items'][0]['message'] ?? '') === 'Ausgeschlossen.', 'Ausgeschlossen nicht importiert');
    $service->clearDecision(1, '210414');

    // 7. „Unstrittig“: Schreibweise VIES, Matchcode, Zahlungsziel; Kontakt Max neu, Eva ergänzt (Telefon 2, Abteilung).
    $pdo->exec("UPDATE customers SET city='Korneuburg' WHERE id=7");
    $ruleRun = $service->enqueue('import', 'rule', 1, null, 42);
    $service->processNext($fetch, $audit);
    $c7 = $pdo->query('SELECT street, tl_match_code, name FROM customers WHERE id=7')->fetch();
    tiCheck($c7['street'] === 'Erwin Schrödinger-Straße 9' && $c7['tl_match_code'] === 'ACS CHEM KORNEUBURG', 'Unstrittig: Schreibweise und Matchcode: '.json_encode($c7).' '.json_encode($service->run((int)$ruleRun['id'])['summary']));
    tiCheck((new App\Tenancy\TenantCustomerPaymentTerms($pdo))->read(1, 7)['payment_terms_days'] === 15, 'Unstrittig: Zahlungsziel aus TL');
    // Abweichendes Telefon kommt ins Info-Feld (Nutzerentscheidung 20.11.2026), leere Abteilung wird gefüllt.
    $eva = $pdo->query("SELECT id, phone, phone_2, department FROM customer_contacts WHERE email='eva@acs.test'")->fetch();
    tiCheck($eva['phone'] === '+43 1 234' && $eva['phone_2'] === null && $eva['department'] === 'Buchhaltung', 'Kontakt aufgefüllt, Telefon bleibt: '.json_encode($eva));
    $evaDiff = $pdo->query('SELECT field, wc_value, tl_value, status, tenant_id FROM customer_contact_tl_differences WHERE contact_id='.(int)$eva['id'])->fetchAll();
    tiCheck(count($evaDiff) === 1 && $evaDiff[0]['field'] === 'phone' && $evaDiff[0]['wc_value'] === '+43 1 234' && $evaDiff[0]['tl_value'] === '+43 1 999' && $evaDiff[0]['status'] === 'open' && (int)$evaDiff[0]['tenant_id'] === 1,
        'Abweichung Telefon offen vorgemerkt: '.json_encode($evaDiff));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_contacts WHERE email='max@acs.test' AND customer_id=7")->fetchColumn() === 1, 'Fehlender Kontakt angelegt');

    // 8. Gemeinsamer Kundenstamm: Mandant 2 mit gleicher UID ergänzt nur TL-Nummer und Zahlungsziel (mit VIES-Adresse „Unstrittig“;
    //    ohne VIES-Adresse „Ändern“, Stufe „Ändern“).
    $changeRow = ['tenant_id' => 2, 'tl_no' => 'X', 'category' => 'change', 'customer_id' => 99, 'payload' => ['base_category' => 'change', 'plan' => ['tl_role' => 'main', 'wc_main_to_branch' => false],
        'differences' => ['tl_no' => ['wc' => '', 'tl' => 'X'], 'payment_days' => ['wc' => '', 'tl' => '45']], 'branches' => []]];
    tiCheck(TranslogicaImportService::classify($changeRow, [99 => true]) === ['kind' => 'change', 'stage' => 'change'] && TranslogicaImportService::classify($changeRow, []) === ['kind' => 'change', 'stage' => 'change'], 'Ändern ist eigene Stufe (Paket E)');
    $m3 = $service->enqueue('import', 'rule', 2, null, 42);
    $service->processNext($fetch, $audit);
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customers WHERE uid_number='ATU30000001'")->fetchColumn() === 1, 'Kein zweites Unternehmen für Mandant 2: '.json_encode($service->run((int)$m3['id'])['summary']['items'] ?? []));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE customer_id=".$neuId." AND tenant_id=2 AND source_customer_number='300001'")->fetchColumn() === 1
        && (new App\Tenancy\TenantCustomerPaymentTerms($pdo))->read(2, $neuId)['payment_terms_days'] === 45, 'Mandant 2: TL-Nummer und Zahlungsziel ergänzt: '.json_encode($service->run((int)$m3['id'])['summary']['items'] ?? []));

    // 9. Rücknahme: Lauf „Unstrittig“ stellt Vorwerte wieder her; geänderte Zeilen bleiben mit Hinweis.
    $pdo->exec("UPDATE customer_contacts SET phone='+43 1 777' WHERE email='max@acs.test'");
    // Rücknahme nur, wenn für den Mandanten nichts wartet oder läuft (Nutzerentscheidung 20.11.2026).
    $waiting = $service->enqueue('dry', 'rule', 1, null, 42);
    try { $service->enqueue('undo', '', 0, null, 42, '', (int)$ruleRun['id']); tiCheck(false, 'Rücknahme trotz offenem Lauf'); } catch (RuntimeException $e) { tiCheck(str_contains($e->getMessage(), 'wartet oder läuft noch ein Lauf (#'.(int)$waiting['id'].')'), 'Rücknahme bei offenem Lauf desselben Mandanten gesperrt'); }
    $service->processNext($fetch, $audit);
    $undo = $service->enqueue('undo', '', 0, null, 42, '', (int)$ruleRun['id']);
    $service->processNext($fetch, $audit);
    $undoRun = $service->run((int)$undo['id']);
    $c7 = $pdo->query('SELECT street, tl_match_code FROM customers WHERE id=7')->fetch();
    tiCheck($c7['street'] === 'Erwin Schrödinger Str 9' && $c7['tl_match_code'] === null && (new App\Tenancy\TenantCustomerPaymentTerms($pdo))->read(1, 7)['payment_terms_days'] === 30, 'Rücknahme: Vorwerte zurück: '.json_encode($c7).json_encode($undoRun['summary']));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_contacts WHERE email='max@acs.test'")->fetchColumn() === 1 && $undoRun['summary']['kept'] === 1, 'Geänderter Kontakt bleibt erhalten und wird gemeldet');
    tiCheck((string)$pdo->query("SELECT department FROM customer_contacts WHERE email='eva@acs.test'")->fetchColumn() === ''
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_contact_tl_differences')->fetchColumn() === 0, 'Ergänzung und vorgemerkte Abweichung zurückgenommen');

    // 10. Rücknahme neu angelegter Unternehmen: verwendetes Unternehmen bleibt, unverwendetes wird vollständig gelöscht.
    $pdo->exec('INSERT INTO offers(customer_id) VALUES('.$neuId.')');
    $undo1 = $service->enqueue('undo', '', 0, null, 42, '', (int)$first['id']);
    $service->processNext($fetch, $audit);
    tiCheck((int)$pdo->query('SELECT COUNT(*) FROM customers WHERE id='.$neuId)->fetchColumn() === 1 && str_contains(implode(' ', $service->run((int)$undo1['id'])['summary']['notes']), 'offers'), 'Verwendetes Unternehmen bleibt');
    $pdo->exec('DELETE FROM offers');
    // Mandant 2 hat das Unternehmen inzwischen ergänzt → erst diesen Lauf, dann den Anlage-Lauf zurücknehmen.
    $undo3 = $service->enqueue('undo', '', 0, null, 42, '', (int)$m3['id']);
    $service->processNext($fetch, $audit);
    $undo1 = $service->enqueue('undo', '', 0, null, 42, '', (int)$first['id']);
    $service->processNext($fetch, $audit);
    tiCheck((int)$pdo->query('SELECT COUNT(*) FROM customers WHERE id='.$neuId)->fetchColumn() === 0
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_addresses WHERE customer_id='.$neuId)->fetchColumn() === 0
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_contacts WHERE customer_id='.$neuId)->fetchColumn() === 0
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids WHERE customer_id='.$neuId)->fetchColumn() === 0
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_relations WHERE customer_id='.$neuId)->fetchColumn() === 0
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_audit WHERE customer_id='.$neuId)->fetchColumn() === 0,
        'Unternehmen vollständig zurückgenommen: '.json_encode($service->run((int)$undo1['id'])['summary']));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_master_audit WHERE customer_id=".$neuId." AND action='delete'")->fetchColumn() >= 5 && in_array('translogica.import_undone', $events, true), 'Rücknahme protokolliert');
    try { $service->enqueue('undo', '', 0, null, 42, '', (int)$first['id']); tiCheck(false, 'Doppelte Rücknahme'); } catch (RuntimeException $e) { tiCheck(str_contains($e->getMessage(), 'bereits zurückgenommen'), 'Doppelte Rücknahme verhindert'); }

    // 11. Zuordnen: TL-Nummer eines neuen Datensatzes einem vorhandenen Unternehmen zuordnen → kein Neuanlegen.
    $service->decide(1, '300001', 'assign', 7, 42);
    $wc = new App\Services\TranslogicaSyncWeConnectData($pdo);
    $rows = App\Services\TranslogicaSyncComparison::compare(App\Services\TranslogicaSyncComparison::plan($addresses, $contacts, $wc->companyTenants()), $wc->load());
    $assigned = array_values(array_filter($rows, static fn(array $r): bool => $r['tl_no'] === '300001' && $r['tenant_id'] === 1))[0];
    tiCheck($assigned['match_type'] === 'assigned' && $assigned['customer_id'] === 7 && $assigned['category'] === 'review', 'Zuordnen: Vergleich nutzt das gewählte Unternehmen: '.json_encode([$assigned['match_type'], $assigned['customer_id'], $assigned['category'], $assigned['payload']['reasons']]));
    tiCheck(count($service->runs(10)) >= 10 && $service->decisions(1, ['300001'])['300001']['customer_name'] === 'ACS Chem GmbH', 'Laufliste und Entscheidungen lesbar');

    echo "translogica_import_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
