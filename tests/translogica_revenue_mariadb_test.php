<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Translogica-Umsatzimport Paket U-A (Konzept _docs/translogica-umsatz-konzept.md, Nutzerfreigabe 20.11.2026):
// Rohdaten, Ableitung nach revenue_facts, Läufe (Erstbefüllung, täglich, Vollabgleich, je Unternehmen, Neuberechnung),
// Zeitplan, Mandantenzuordnung – gegen eine isolierte MariaDB mit produktiver Tabellenstruktur und simulierter TL-Quelle.
use App\Services\TranslogicaRevenueRules;
use App\Services\TranslogicaRevenueSource;
use App\Services\TranslogicaRevenueSync;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
const ADDR_A = 'AAAAAAAA-0000-0000-0000-000000000001';
const ADDR_B = 'BBBBBBBB-0000-0000-0000-000000000002';
function trCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function g(int $n): string { return sprintf('00000000-0000-0000-0000-%012d', $n); }

// --- Reine Regeln (ohne Datenbank) ---
$tours = [g(901) => ['tour_id' => g(901), 'cfg_company_id' => WZ, 'km_full' => 380, 'km_empty' => 40, 'km_total' => 420, 'sending_count' => 2, 'sending_km' => 400]];
$sending = static fn(array $o): array => $o + ['sending_type' => 0, 'tour_id' => g(901), 'cost_eur' => 0, 'price_eur' => 0, 'km_toll' => 0, 'km_free' => 0, 'weight_kg' => 0, 'quantity' => 1,
    'unit' => 'Ladung', 'loading_meter' => 0, 'loading_country' => 'IT', 'loading_zip' => '25028', 'loading_city' => 'Verolanuova', 'unloading_country' => 'AT', 'unloading_zip' => '6460',
    'unloading_city' => 'Imst', 'seq_order' => 1, 'seq_loading' => 1, 'seq_unloading' => 1];
$order = ['order_no' => 'A1', 'cfg_company_id' => WZ, 'order_value_eur' => 1330.22, 'first_loading_at' => '2026-11-02 08:00:00', 'order_date' => '2026-10-29 08:03:45', 'is_canceled' => 0, 'is_cleared' => 1,
    'customer_no' => '210594', 'billing_customer_no' => '210594', 'customer_name' => 'Karl Bachl', 'team' => 'WE Strasse ITALIEN', 'dispatcher' => 'Stefan Zwilak'];
$r = TranslogicaRevenueRules::derive($order, [$sending(['km_toll' => 280, 'km_free' => 20, 'cost_eur' => 1000, 'weight_kg' => 15000])], $tours,
    [['category_id' => TranslogicaRevenueRules::DIESEL_CATEGORY_ID, 'amount_eur' => 21.30], ['category_id' => g(5), 'amount_eur' => 1308.92]],
    [['document_no' => '20260136809', 'document_type' => 2, 'document_date' => '2026-11-10', 'amount_eur' => 1330.22],
     ['document_no' => '20260136819', 'document_type' => 5, 'document_date' => '2026-11-10', 'amount_eur' => 1330.22],
     ['document_no' => '20260136820', 'document_type' => 1, 'document_date' => '2026-11-10', 'amount_eur' => 1330.22]]);
trCheck($r['counts'] && $r['period_month'] === '2026-11-01', 'Monat nach erstem Ladedatum');
trCheck(abs($r['invoiced'] - 1330.22) < 0.001, 'Storno und Neurechnung: verrechnet = 1.330,22');
trCheck(abs($r['costs'] - 1000) < 0.001 && abs($r['contribution_margin'] - 330.22) < 0.001, 'Kosten/DB');
trCheck(abs($r['diesel'] - 21.30) < 0.001, 'Dieselzuschlag aus Kategorie Treibstoffzuschlag');
trCheck(abs($r['km_full'] - 285.0) < 0.01 && abs($r['km_empty'] - 30.0) < 0.01, 'Tour-km anteilig nach Sendungs-km (300/400)');
trCheck($r['raw']['1. Ladeort'] === 'IT-25028 Verolanuova' && $r['raw']['Letzter Entladeort'] === 'AT-6460 Imst', 'Relation');
trCheck(str_contains($r['raw']['Belege'], '20260136819 (Storno Rechnung, 10.11.2026, -1.330,22 €)'), 'Belegliste mit Vorzeichen');
$fremd = TranslogicaRevenueRules::derive($order, [$sending(['cost_eur' => 500, 'tour_id' => g(902)])], [g(902) => ['tour_id' => g(902), 'cfg_company_id' => GM, 'km_full' => 0, 'km_empty' => 0, 'km_total' => 0, 'sending_count' => 1, 'sending_km' => 0]], [], []);
trCheck($fremd['costs'] == 0.0, 'Kosten nur auf Touren derselben Firma');
$haupt = TranslogicaRevenueRules::derive($order, [$sending(['sending_type' => 1, 'tour_id' => null, 'weight_kg' => 8000, 'cost_eur' => 999]),
    $sending(['sending_type' => 2, 'weight_kg' => 4000, 'cost_eur' => 300]), $sending(['sending_type' => 2, 'weight_kg' => 4000, 'cost_eur' => 200])], $tours, [], []);
trCheck(abs($haupt['weight_kg'] - 8000) < 0.001 && abs($haupt['costs'] - 500) < 0.001, 'Haupt-/Teilsendung: Gewicht aus Typ 1, Kosten aus Typ 2');
trCheck(!TranslogicaRevenueRules::derive(['is_canceled' => 1] + $order, [], [], [], [])['counts'], 'Stornierter Auftrag zählt nicht');

// --- Isolierte MariaDB ---
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
trCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
trCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
trCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_revenue_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    foreach (require __DIR__.'/fixtures_revenue_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    foreach (['518_translogica_sync_preview.sql', '528_translogica_revenue.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    $pdo->exec("CREATE TABLE change_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
        entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL,
        ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL,
        reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,customer_type_code,created_at,updated_at) VALUES
        (22,'K00022','Karl Bachl Ges.m.b.H.','Karl Bachl Ges.m.b.H.','Weg 1','4782','Sankt Florian am Inn','AT','company',NOW(),NOW()),
        (23,'K00023','Andere GmbH','Andere GmbH','Weg 2','1010','Wien','AT','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES
        ('translogica',1,'".ADDR_A."',22,'210594',1,NOW(),NOW()),('translogica',1,'".ADDR_B."',23,'200001',1,NOW(),NOW())");

    // Simulierte Translogica-Quelle.
    $tl = new class(new PDO('sqlite::memory:')) extends TranslogicaRevenueSource {
        public array $orders = []; public array $sendings = []; public array $tours = []; public array $prices = []; public array $documents = [];
        public array $changed = []; public string $clock = '2026-11-20 10:00:00'; public int $loads = 0;
        public function orderPage(string $afterOrderNo, int $limit): array {
            $rows = array_filter($this->orders, static fn(array $o): bool => strcmp($o['order_no'], $afterOrderNo) > 0 && $o['first_loading_at'] >= '2022-01-01');
            usort($rows, static fn(array $a, array $b): int => strcmp($a['order_no'], $b['order_no']));
            $out = [];
            foreach (array_slice($rows, 0, $limit) as $o) { $out[$o['order_no']] = $o['order_id']; }
            return $out;
        }
        public function changedOrderIds(string $since): array { return $this->changed; }
        public function orderIdsForCustomers(array $addressIds): array {
            return array_values(array_map(static fn(array $o): string => $o['order_id'], array_filter($this->orders, static fn(array $o): bool => in_array($o['customer_address_id'], $addressIds, true))));
        }
        public function now(): string { return $this->clock; }
        public function load(array $orderIds): array {
            $this->loads++;
            $pick = static fn(array $rows): array => array_values(array_filter($rows, static fn(array $r): bool => in_array($r['order_id'], $orderIds, true)));
            $tourIds = array_column($pick($this->sendings), 'tour_id');
            return ['orders' => $pick($this->orders), 'sendings' => $pick($this->sendings), 'prices' => $pick($this->prices), 'documents' => $pick($this->documents),
                'tours' => array_values(array_filter($this->tours, static fn(array $t): bool => in_array($t['tour_id'], $tourIds, true)))];
        }
    };
    $o = static fn(int $n, array $x): array => $x + ['order_id' => g($n), 'order_no' => sprintf('A2026%05d', $n), 'cfg_company_id' => WZ, 'customer_address_id' => ADDR_A, 'customer_no' => '210594',
        'customer_name' => 'Karl Bachl Ges.m.b.H.', 'billing_address_id' => ADDR_A, 'billing_customer_no' => '210594', 'order_date' => '2026-10-27 13:00:00', 'first_loading_at' => '2026-10-28 08:00:00',
        'is_canceled' => 0, 'is_cleared' => 1, 'order_value_eur' => '1221.3000', 'team' => 'WE Strasse ITALIEN', 'dispatcher' => 'Stefan Zwilak', 'tl_updated_at' => '2026-10-28 09:00:00'];
    $s = static fn(int $n, int $order, array $x): array => $sending($x + ['sending_id' => g($n), 'order_id' => g($order), 'parent_sending_id' => null]);
    $tl->orders = [$o(1, []), $o(2, ['order_value_eur' => '1330.2200', 'first_loading_at' => '2026-11-02 08:00:00']), $o(3, ['is_canceled' => 1]),
        $o(4, ['cfg_company_id' => GM]), $o(5, ['customer_address_id' => ADDR_B, 'customer_no' => '200001', 'customer_name' => 'Andere GmbH', 'order_value_eur' => '800']),
        $o(6, ['order_value_eur' => '200']), $o(7, ['first_loading_at' => '2021-12-30 08:00:00'])];
    $tl->tours = [['tour_id' => g(901), 'tour_no' => 'F1', 'cfg_company_id' => WZ, 'km_full' => 621, 'km_empty' => 125, 'km_total' => 746, 'sending_count' => 1, 'sending_km' => 621],
        ['tour_id' => g(902), 'tour_no' => 'F2', 'cfg_company_id' => WZ, 'km_full' => 380, 'km_empty' => 0, 'km_total' => 380, 'sending_count' => 2, 'sending_km' => 400],
        ['tour_id' => g(903), 'tour_no' => 'F3', 'cfg_company_id' => GM, 'km_full' => 100, 'km_empty' => 0, 'km_total' => 100, 'sending_count' => 1, 'sending_km' => 100]];
    $tl->sendings = [$s(101, 1, ['km_toll' => 591, 'km_free' => 30, 'cost_eur' => '1022.02', 'weight_kg' => '15000']), $s(102, 2, ['tour_id' => g(901), 'cost_eur' => 1000]),
        $s(104, 4, ['tour_id' => g(903), 'cost_eur' => 50]), $s(105, 5, ['tour_id' => g(902), 'km_toll' => 300, 'cost_eur' => 600]), $s(106, 6, ['tour_id' => g(902), 'km_toll' => 100, 'cost_eur' => 150])];
    $tl->prices = [['order_id' => g(1), 'category_id' => TranslogicaRevenueRules::DIESEL_CATEGORY_ID, 'category_title' => 'Treibstoffzuschlag', 'amount_eur' => '21.30', 'position_count' => 1]];
    $tl->documents = [['order_id' => g(2), 'document_id' => g(801), 'document_no' => '20260136809', 'document_type' => 2, 'document_date' => '2026-11-10', 'amount_eur' => '1330.22'],
        ['order_id' => g(2), 'document_id' => g(802), 'document_no' => '20260136819', 'document_type' => 5, 'document_date' => '2026-11-10', 'amount_eur' => '1330.22'],
        ['order_id' => g(2), 'document_id' => g(803), 'document_no' => '20260136820', 'document_type' => 1, 'document_date' => '2026-11-10', 'amount_eur' => '1330.22']];
    $factory = static fn() => $tl;
    $sync = new TranslogicaRevenueSync($pdo);
    $fact = static function (string $no) use ($pdo): ?array { $st = $pdo->prepare("SELECT * FROM revenue_facts WHERE source='translogica' AND external_revenue_id=?"); $st->execute([$no]); return $st->fetch() ?: null; };
    $monday = new DateTimeImmutable('2026-11-23 00:30:00', new DateTimeZone('Europe/Vienna'));

    // Ausgeschaltet: nichts passiert.
    $_ENV['TRANSLOGICA_REVENUE_ENABLED'] = '0';
    trCheck($sync->processNext($factory, $monday)['status'] === 'idle' && (int)$pdo->query('SELECT COUNT(*) FROM translogica_revenue_runs')->fetchColumn() === 0, 'Schalter aus');
    $_ENV['TRANSLOGICA_REVENUE_ENABLED'] = '1';

    // Erstbefüllung startet automatisch.
    $res = $sync->processNext($factory, $monday);
    trCheck($res['status'] === 'done' && $res['type'] === 'initial', 'Erstbefüllung: '.json_encode($res));
    trCheck((int)$pdo->query("SELECT COUNT(*) FROM translogica_orders")->fetchColumn() === 6, 'Rohdaten: 6 Aufträge ab 2022 (A7 vor 2022 nicht)');
    trCheck((int)$pdo->query("SELECT COUNT(*) FROM revenue_facts WHERE source='translogica'")->fetchColumn() === 5, 'Buchungen ohne stornierten Auftrag');
    $f1 = $fact('A202600001');
    trCheck($f1 !== null && (int)$f1['customer_id'] === 22 && (int)$f1['tenant_id'] === 1 && $f1['period_month'] === '2026-10-01' && abs((float)$f1['revenue'] - 1221.30) < 0.001
        && abs((float)$f1['costs'] - 1022.02) < 0.001 && abs((float)$f1['contribution_margin'] - 199.28) < 0.001, 'Buchung A1: '.json_encode($f1));
    $raw = json_decode((string)$f1['raw_json'], true);
    trCheck($raw['Dieselzuschlag'] === '21,30 €' && $raw['Last-km Tour (anteilig)'] === '621' && $raw['Leer-km Tour (anteilig)'] === '125', 'Quelldaten A1');
    trCheck(json_decode((string)$fact('A202600002')['raw_json'], true)['Verrechnet'] === '1.330,22 €', 'Verrechnet A2');
    $f4 = $fact('A202600004');
    trCheck((int)$f4['tenant_id'] === 2 && $f4['customer_id'] === null, 'GlobalMind-Auftrag ohne GM-Zuordnung bleibt offen');
    trCheck($fact('A202600003') === null, 'Storniert: keine Buchung');
    $f5 = json_decode((string)$fact('A202600005')['raw_json'], true); $f6 = json_decode((string)$fact('A202600006')['raw_json'], true);
    trCheck($f5['Last-km Tour (anteilig)'] === '285' && $f6['Last-km Tour (anteilig)'] === '95', 'Gemeinsame Tour anteilig');
    trCheck((int)$fact('A202600005')['customer_id'] === 23, 'Zweiter Kunde');
    trCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name LIKE 'translogica_order%'")->fetchColumn() === 0, 'Rohdaten nicht im Änderungsprotokoll');
    trCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name = 'customers'")->fetchColumn() > 0, 'Änderungsprotokoll im Test aktiv');
    $file = $pdo->query("SELECT * FROM revenue_import_files")->fetch();
    trCheck($file && $file['detected_source'] === 'translogica' && (int)$file['total_rows'] === 5, 'Importlauf-Eintrag');

    // Vor 1:00 kein täglicher Lauf, danach genau einer.
    trCheck($sync->processNext($factory, $monday)['status'] === 'idle', 'Vor 1:00 nichts');
    $tl->changed = [g(1)];
    $tl->orders[0]['order_value_eur'] = '1300.0000';
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES ('translogica',2,'".ADDR_A."',22,'210594',1,NOW(),NOW())");
    $loads = $tl->loads;
    $res = $sync->processNext($factory, $monday->setTime(1, 5));
    trCheck($res['status'] === 'done' && $res['type'] === 'daily', 'Täglicher Lauf');
    trCheck($tl->loads === $loads + 1, 'Täglich nur geänderte Aufträge laden');
    trCheck(abs((float)$fact('A202600001')['revenue'] - 1300) < 0.001, 'Geänderter Auftragswert übernommen');
    trCheck((int)$fact('A202600004')['customer_id'] === 22, 'Neue GM-Zuordnung durch Neuberechnung übernommen');
    trCheck($sync->processNext($factory, $monday->setTime(3, 0))['status'] === 'idle', 'Kein zweiter Tageslauf');

    // Sonntag: Vollabgleich, gelöschter Auftrag fällt heraus, Wiederholung idempotent.
    $tl->orders = array_values(array_filter($tl->orders, static fn(array $x): bool => $x['order_id'] !== g(6)));
    $sunday = new DateTimeImmutable('2026-11-29 01:10:00', new DateTimeZone('Europe/Vienna'));
    $res = $sync->processNext($factory, $sunday);
    trCheck($res['status'] === 'done' && $res['type'] === 'full', 'Vollabgleich sonntags');
    trCheck($fact('A202600006') === null && $pdo->query("SELECT removed_at FROM translogica_orders WHERE order_id='".g(6)."'")->fetchColumn() !== null, 'Gelöschter Auftrag entfernt');
    trCheck(json_decode((string)$fact('A202600005')['raw_json'], true)['Last-km Tour (anteilig)'] === '285', 'Tour-km unverändert nach Entfernen (Tour aus TL-Summe)');
    $full = $pdo->query("SELECT * FROM translogica_revenue_runs WHERE run_type='full'")->fetch();
    trCheck((int)$full['changed_count'] === 0 && (int)$full['removed_count'] === 1, 'Vollabgleich: unverändert erkannt '.json_encode($full));
    trCheck((int)$pdo->query("SELECT COUNT(*) FROM revenue_facts WHERE source='translogica'")->fetchColumn() === 4, 'Keine Dubletten');

    // Umsätze einlesen je Unternehmen.
    $tl->orders[] = $o(8, ['order_value_eur' => '580']);
    $tl->sendings[] = $s(108, 8, ['tour_id' => null]);
    $run = $sync->enqueue('customer', 22, 42);
    trCheck(!$run['reused'] && $sync->enqueue('customer', 22, 42)['reused'], 'Einzellauf nicht doppelt');
    trCheck($sync->customerStatus(22)['pending'], 'Status: läuft');
    $res = $sync->processNext($factory, $sunday->setTime(10, 0));
    trCheck($res['status'] === 'done' && $res['type'] === 'customer' && (int)$fact('A202600008')['customer_id'] === 22, 'Einlesen je Unternehmen');
    $st = $sync->customerStatus(22);
    trCheck(!$st['pending'] && $st['last'] !== null, 'Status: zuletzt eingelesen');
    trCheck($pdo->query("SELECT COUNT(*) FROM translogica_revenue_runs WHERE run_type='customer' AND customer_id=22")->fetchColumn() == 1, 'Ein Lauf');

    // Sperre: parallel laufender Worker.
    $other = new PDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $other->query("SELECT GET_LOCK('weconnect_translogica_revenue_worker', 0)");
    trCheck($sync->processNext($factory, $sunday)['status'] === 'busy', 'Sperre');
    $other->query("SELECT RELEASE_LOCK('weconnect_translogica_revenue_worker')");

    // Fehler werden protokolliert, nicht verschluckt.
    $sync->enqueue('customer', 23, 42);
    $res = $sync->processNext(static function () { throw new RuntimeException('TL nicht erreichbar'); }, $sunday);
    trCheck($res['status'] === 'failed' && $sync->customerStatus(23)['failed'] === 'TL nicht erreichbar', 'Fehlerprotokoll');

    echo "translogica_revenue_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
