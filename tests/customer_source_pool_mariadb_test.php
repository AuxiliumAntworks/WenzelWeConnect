<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Adresspool „Systemadressen/Systemansprechpartner“ Paket 1 (Konzept _docs/adresspool-konzept.md, Nutzerauftrag 21.11.2026):
// Spiegeln, Zuordnung (Verknüpfung → UID, nie über Nummern), keine Schreibzugriffe auf den Stamm, Quelländerungen,
// Zeitplan, Umsatzzuordnung über den Pool, abgeschalteter TL-Import und abgeschaltete Feldsperre –
// gegen eine isolierte MariaDB mit produktiver Tabellenstruktur und simulierter TL-Quelle.
use App\Services\CustomerSourcePool;
use App\Services\TranslogicaFieldLock;
use App\Services\TranslogicaImportService;
use App\Services\TranslogicaPoolSource;
use App\Services\TranslogicaRevenueSync;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
function poolCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function addr(string $letter): string { return str_repeat($letter, 8).'-0000-0000-0000-000000000001'; }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
poolCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
poolCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
poolCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_source_pool_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    foreach (require __DIR__.'/fixtures_revenue_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    foreach (['518_translogica_sync_preview.sql', '527_translogica_import_foundation.sql', '528_translogica_revenue.sql', '530_customer_source_pool.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        // Zweimal ausführen: Migrationen müssen wiederholbar sein.
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    $pdo->exec("CREATE TABLE change_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
        entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL,
        ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL,
        reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code,customer_type_code,created_at,updated_at) VALUES
        (22,'K00022','Karl Bachl Ges.m.b.H.','Karl Bachl Ges.m.b.H.','ATU11111111','Weg 1','4782','Sankt Florian am Inn','AT','company',NOW(),NOW()),
        (23,'K00023','Andere GmbH','Andere GmbH','ATU22222222','Weg 2','1010','Wien','AT','company',NOW(),NOW()),
        (24,'K00024','Doppel A GmbH','Doppel A GmbH','ATU33333333','Weg 3','1010','Wien','AT','company',NOW(),NOW()),
        (25,'K00025','Doppel B GmbH','Doppel B GmbH','ATU 3333 3333','Weg 4','1010','Wien','AT','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES
        ('translogica',1,'".addr('A')."',22,'210594',1,NOW(),NOW())");
    $masterState = static function () use ($pdo): string {
        $parts = [];
        foreach (['customers', 'customer_addresses', 'customer_contacts', 'customer_external_ids', 'customer_tenant_relations'] as $table) {
            $parts[$table] = $pdo->query('SELECT * FROM `'.$table.'` ORDER BY 1, 2')->fetchAll();
        }
        return hash('sha256', (string)json_encode($parts));
    };
    $before = $masterState();

    $tl = new class(new PDO('sqlite::memory:')) extends TranslogicaPoolSource {
        public array $a = []; public array $c = []; public int $calls = 0;
        public function addresses(): array { $this->calls++; return $this->a; }
        public function contacts(): array { return $this->c; }
    };
    $row = static fn(string $company, string $address, array $x): array => $x + ['cfg_company_id' => $company, 'address_id' => $address, 'tl_no' => '210594', 'match_code' => 'MC',
        'name1' => 'Firma', 'name2' => null, 'street' => 'Straße 1', 'zip' => '1010', 'city' => 'Wien', 'country' => 'AT', 'uid' => '', 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 3, 'last_invoice' => '2026-10-01', 'orders' => 4, 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $tl->a = [
        $row(WZ, addr('A'), ['uid' => 'ATU99999999']),                         // Verknüpfung geht vor UID
        $row(WZ, addr('B'), ['uid' => 'ATU 2222 2222', 'invoices' => 0, 'orders' => 7]), // UID (Schreibweise ausgeglichen), nur Auftraggeber
        $row(GM, strtolower(addr('A')), ['uid' => 'ATU99999999']),             // gleiche Adresse, anderer Mandant → Verknüpfung des anderen Mandanten
        $row(WZ, addr('D'), ['uid' => 'ATU33333333']),                         // UID bei zwei Unternehmen
        $row(WZ, addr('E'), ['uid' => 'DE444444444']),                         // UID unbekannt → Neuanlage später
        $row(WZ, addr('F'), ['uid' => '', 'allocation_type' => 2]),            // ohne UID → Prüfung
        $row('00000000-0000-0000-0000-00000000DEAD', addr('G'), ['uid' => 'ATU11111111']), // unbekannte Firma
        $row(WZ, addr('A'), ['uid' => 'ATU99999999']),                         // doppelt geliefert
    ];
    $tl->c = [
        ['contact_id' => 'C0000000-0000-0000-0000-000000000001', 'address_id' => addr('A'), 'first_name' => 'Karl', 'last_name' => 'Bachl', 'email' => 'k@example.invalid', 'phone' => '+43 1',
            'mobile' => null, 'phone_private' => null, 'responsible_for' => null, 'salutation' => 'Herr', 'title' => null, 'language_culture' => 'de-AT', 'is_primary' => 1, 'is_invoice_contact' => 0,
            'is_dunning_contact' => 0, 'is_cmr_contact' => 0, 'is_payment_advice_contact' => 0],
        ['contact_id' => 'C0000000-0000-0000-0000-000000000002', 'address_id' => addr('E'), 'first_name' => 'Eva', 'last_name' => 'Neu', 'email' => null, 'phone' => null,
            'mobile' => null, 'phone_private' => null, 'responsible_for' => null, 'salutation' => null, 'title' => null, 'language_culture' => null],
    ];
    $pool = new CustomerSourcePool($pdo);
    $factory = static fn(): TranslogicaPoolSource => $tl;
    $tz = new DateTimeZone('Europe/Vienna');
    $get = static function (int $tenant, string $address) use ($pdo): ?array {
        $s = $pdo->prepare("SELECT * FROM customer_source_addresses WHERE source='translogica' AND tenant_id=? AND source_address_id=?");
        $s->execute([$tenant, $address]);
        return $s->fetch() ?: null;
    };

    // Erster Lauf sofort (auch vor 0:30).
    $res = $pool->runIfDue($factory, new DateTimeImmutable('2026-11-23 00:10:00', $tz));
    poolCheck($res['status'] === 'done', 'Erster Lauf: '.json_encode($res));
    poolCheck($res['addresses'] === 6 && $res['skipped_company'] === 1 && $res['new_rows'] === 6, 'Zählung: '.json_encode($res));
    $a = $get(1, addr('A'));
    poolCheck((int)$a['customer_id'] === 22 && $a['assignment_source'] === 'mapping', 'Verknüpfung vor UID');
    poolCheck($a['payment_json'] !== null && json_decode((string)$a['payment_json'], true)['pay_net_days'] === 30 && (int)$a['is_fibu_address'] === 1, 'Zahlung und FiBu gespiegelt');
    $b = $get(1, addr('B'));
    poolCheck((int)$b['customer_id'] === 23 && $b['assignment_source'] === 'uid' && (int)$b['is_billed'] === 0 && (int)$b['is_order_customer'] === 1 && (int)$b['order_count'] === 7, 'UID-Zuordnung, Auftraggeber ohne Rechnung');
    poolCheck((int)$get(2, addr('A'))['customer_id'] === 22, 'Anderer Mandant: Verknüpfung derselben TL-Adresse');
    $d = $get(1, addr('D'));
    poolCheck($d['customer_id'] === null && $d['assignment_source'] === 'ambiguous', 'UID bei mehreren Unternehmen: keine Zuordnung');
    poolCheck($get(1, addr('E'))['assignment_source'] === 'new' && $get(1, addr('E'))['customer_id'] === null, 'UID unbekannt: offen für Neuanlage');
    poolCheck($get(1, addr('F'))['assignment_source'] === 'no_uid', 'Ohne UID: Prüfung');
    $contacts = $pdo->query("SELECT source_contact_id, customer_id FROM customer_source_contacts ORDER BY source_contact_id")->fetchAll();
    poolCheck(count($contacts) === 2 && (int)$contacts[0]['customer_id'] === 22 && $contacts[1]['customer_id'] === null, 'Systemansprechpartner: '.json_encode($contacts));
    poolCheck($masterState() === $before, 'Stamm unverändert (Unternehmen, Adressen, Ansprechpartner, Verknüpfungen, Mandantenbeziehungen)');
    poolCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name IN ('customer_source_addresses','customer_source_contacts')")->fetchColumn() === 0, 'Pooldaten nicht im Änderungsprotokoll');
    poolCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name = 'customer_source_pool_runs'")->fetchColumn() === 2, 'Laufprotokoll im Änderungsprotokoll');

    // Am selben Tag kein zweiter Lauf; nächster Tag erst ab 0:30.
    poolCheck($pool->runIfDue($factory, new DateTimeImmutable('2026-11-23 00:40:00', $tz))['status'] === 'idle', 'Kein zweiter Lauf am Tag');
    poolCheck($pool->runIfDue($factory, new DateTimeImmutable('2026-11-24 00:20:00', $tz))['status'] === 'idle', 'Vor 0:30 nichts');

    // Manuelle Zuordnung bleibt, Quelländerung wird erkannt, verschwundene Adresse markiert.
    $pdo->exec("UPDATE customer_source_addresses SET customer_id=24, assignment_source='manual' WHERE tenant_id=1 AND source_address_id='".addr('D')."'");
    $tl->a[1]['street'] = 'Neue Straße 9';
    unset($tl->a[5]);
    $tl->c[0]['email'] = 'neu@example.invalid';
    $res = $pool->runIfDue($factory, new DateTimeImmutable('2026-11-24 00:35:00', $tz));
    poolCheck($res['status'] === 'done' && $res['changed'] === 1 && $res['missing'] === 1 && $res['new_rows'] === 0, 'Zweiter Lauf: '.json_encode($res));
    $b2 = $get(1, addr('B'));
    poolCheck($b2['street'] === 'Neue Straße 9' && $b2['source_changed_at'] === '2026-11-24 00:35:00', 'Quelländerung');
    poolCheck($get(1, addr('A'))['source_changed_at'] === null, 'Unveränderte Adresse ohne Änderungsdatum');
    poolCheck((int)$get(1, addr('D'))['customer_id'] === 24 && $get(1, addr('D'))['assignment_source'] === 'manual', 'Manuelle Zuordnung bleibt');
    poolCheck($get(1, addr('F'))['missing_since'] === '2026-11-24 00:35:00', 'In Quelle entfernt');
    $c1 = $pdo->query("SELECT * FROM customer_source_contacts WHERE source_contact_id='C0000000-0000-0000-0000-000000000001'")->fetch();
    poolCheck($c1['email'] === 'neu@example.invalid' && $c1['source_changed_at'] === '2026-11-24 00:35:00', 'Ansprechpartner geändert');
    poolCheck($masterState() === $before, 'Stamm weiterhin unverändert');

    // Fehler: protokolliert, Wiederholung frühestens nach 15 Minuten.
    $fail = static function (): TranslogicaPoolSource { throw new RuntimeException('TL nicht erreichbar'); };
    $res = $pool->runIfDue($fail, new DateTimeImmutable('2026-11-25 00:31:00', $tz));
    poolCheck($res['status'] === 'failed' && $res['error'] === 'TL nicht erreichbar', 'Fehlerprotokoll');
    poolCheck($pool->runIfDue($factory, new DateTimeImmutable('2026-11-25 00:40:00', $tz))['status'] === 'idle', 'Wartezeit nach Fehler');
    poolCheck($pool->runIfDue($factory, new DateTimeImmutable('2026-11-25 00:47:00', $tz))['status'] === 'done', 'Wiederholung nach Fehler');

    // Sperre: paralleler Worker.
    $other = new PDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $other->query("SELECT GET_LOCK('wc_customer_source_pool', 0)");
    poolCheck($pool->runIfDue($factory, new DateTimeImmutable('2026-11-26 01:00:00', $tz))['status'] === 'busy', 'Sperre');
    $other->query("SELECT RELEASE_LOCK('wc_customer_source_pool')");

    // Umsatzzuordnung: Verknüpfung zuerst, sonst Systemadresse desselben Mandanten.
    $pdo->exec("UPDATE customer_source_addresses SET customer_id=25, assignment_source='manual' WHERE tenant_id=1 AND source_address_id='".addr('E')."'");
    $sync = new TranslogicaRevenueSync($pdo);
    $mappings = (new ReflectionMethod($sync, 'mappings'))->invoke($sync, [addr('A'), addr('B'), addr('E')]);
    $pick = new ReflectionMethod($sync, 'pickMapping');
    $mA = $pick->invoke($sync, $mappings[addr('A')] ?? [], 1);
    poolCheck($mA !== null && (int)$mA['customer_id'] === 22 && $mA['id'] !== null, 'Umsatz: TL-Verknüpfung zuerst');
    $mB = $pick->invoke($sync, $mappings[addr('B')] ?? [], 1);
    poolCheck($mB !== null && (int)$mB['customer_id'] === 23 && $mB['id'] === null && !isset($mB['pool']), 'Umsatz: Systemadresse (UID-Zuordnung)');
    poolCheck((int)$pick->invoke($sync, $mappings[addr('E')] ?? [], 1)['customer_id'] === 25, 'Umsatz: manuell zugeordnete Systemadresse');
    poolCheck($pick->invoke($sync, $mappings[addr('E')] ?? [], 2) === null, 'Umsatz: Systemadresse nur im eigenen Mandanten');

    // Rückbau: TL-Import schreibt nicht mehr, Feldsperre abgeschaltet.
    $import = new TranslogicaImportService($pdo);
    try { $import->enqueue('import', 'new', 1, null, 1); poolCheck(false, 'Import darf nicht eingereiht werden'); }
    catch (RuntimeException $e) { poolCheck($e->getMessage() === TranslogicaImportService::IMPORT_DISABLED_MESSAGE, 'Import abgeschaltet: '.$e->getMessage()); }
    try { $import->enqueue('import', 'single', 1, null, 1, '210594'); poolCheck(false, 'Einzelimport darf nicht eingereiht werden'); }
    catch (RuntimeException $e) { poolCheck($e->getMessage() === TranslogicaImportService::IMPORT_DISABLED_MESSAGE, 'Einzelimport abgeschaltet'); }
    $dry = $import->enqueue('dry', 'new', 1, null, 1);
    poolCheck($dry['mode'] === 'dry' && $dry['status'] === 'queued', 'Trockenlauf bleibt möglich');
    $pdo->exec("INSERT INTO translogica_import_runs (mode, stage, tenant_id, status, requested_by, created_at) VALUES ('import','new',1,'queued',1,NOW())");
    $pdo->exec("DELETE FROM translogica_import_runs WHERE mode='dry'");
    $res = $import->processNext(static fn(): array => ['addresses' => [], 'contacts' => []]);
    poolCheck($res['status'] === 'failed' && $res['error'] === TranslogicaImportService::IMPORT_DISABLED_MESSAGE, 'Eingereihter Altlauf wird nicht ausgeführt: '.json_encode($res));
    poolCheck($masterState() === $before, 'Stamm nach Import-Versuchen unverändert');
    $lock = TranslogicaFieldLock::forCustomer($pdo, 22);
    poolCheck($lock === ['linked' => false, 'tenants' => []] && !TranslogicaFieldLock::paymentLocked($lock, 1), 'Feldsperre abgeschaltet trotz TL-Verknüpfung');

    echo "customer_source_pool_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
