<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Adresspool Paket 2 (Nutzerentscheidungen 23.11.2026): Shipping.net-Adressen automatisch als Systemadressen –
// jede neue CSV im Eingang, nur HasSalesVolumeSince2022 = true, Mandant aus der Einstellung (Startwert Wenzel per Migration 533),
// Zuordnung manuell → SN-Verknüpfung → UID (nie über Nummern), Stamm unverändert, Archiv success/ bzw. error/,
// Anzeige/Zuordnen gemeinsam mit Translogica, abgeschalteter schreibender SN-Abgleich –
// gegen eine isolierte MariaDB mit produktiver Tabellenstruktur.
use App\Services\CustomerSourceLinks;
use App\Services\CustomerSourcePool;
use App\Services\ShippingnetAddressCsv;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressQueue;
use App\Services\ShippingnetAddressSettings;
use App\Services\ShippingnetAddressWriteGate;
use App\Services\ShippingnetPoolSource;
use App\Services\TranslogicaPoolSource;

function snCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
snCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
snCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
snCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_source_sn_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
$inbox = sys_get_temp_dir().'/wc-sn-pool-'.bin2hex(random_bytes(6));
mkdir($inbox, 0700, true);
try {
    ShippingnetAddressWriteGate::$enabled = false;
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    foreach (require __DIR__.'/fixtures_revenue_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    foreach (['518_translogica_sync_preview.sql', '527_translogica_import_foundation.sql', '528_translogica_revenue.sql', '530_customer_source_pool.sql',
        '532_customer_source_links.sql', '533_shippingnet_pool_tenant.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        // Zweimal ausführen: Migrationen müssen wiederholbar sein.
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    $pdo->exec("CREATE TABLE change_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
        entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL,
        ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL,
        reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);

    // Migration 533: Startwert Wenzel, genau eine Zeile; vorhandener Wert bleibt.
    snCheck((int)$pdo->query("SELECT COUNT(*) FROM offer_settings WHERE setting_key = 'shippingnet_pool_tenant_id'")->fetchColumn() === 1, 'Migration 533 legt genau eine Einstellung an');
    snCheck(ShippingnetAddressSettings::poolTenant($pdo) === 1, 'Startwert Mandant Wenzel');
    $pdo->exec("UPDATE offer_settings SET setting_value = '3' WHERE setting_key = 'shippingnet_pool_tenant_id'");
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/533_shippingnet_pool_tenant.sql')) as $sql) { $pdo->exec($sql); }
    snCheck(ShippingnetAddressSettings::poolTenant($pdo) === 3, 'Migration 533 überschreibt keinen vorhandenen Wert');
    $pdo->exec("UPDATE offer_settings SET setting_value = '1' WHERE setting_key = 'shippingnet_pool_tenant_id'");
    snCheck(ShippingnetAddressSettings::load($pdo)['pool_tenant_id'] === 1, 'Einstellung in load()');

    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code,customer_type_code,created_at,updated_at) VALUES
        (22,'K00022','Karl Bachl Ges.m.b.H.','Karl Bachl Ges.m.b.H.','ATU11111111','Weg 1','4782','Sankt Florian am Inn','AT','company',NOW(),NOW()),
        (23,'K00023','Verknüpft GmbH','Verknüpft GmbH','DE111111111','Hauptstr. 1','80331','München','DE','company',NOW(),NOW()),
        (24,'K00024','Doppel A GmbH','Doppel A GmbH','ATU33333333','Weg 3','1010','Wien','AT','company',NOW(),NOW()),
        (25,'K00025','Doppel B GmbH','Doppel B GmbH','ATU 3333 3333','Weg 4','1010','Wien','AT','company',NOW(),NOW()),
        (26,'K00026','Alt verknüpft GmbH','Alt verknüpft GmbH','','Ring 2','8010','Graz','AT','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,label,name,street,zip,city,country_code,created_at,updated_at) VALUES
        (101,22,'branch','Lager Wels','Bachl Wels','Logistikpark 12','4600','Wels','AT',NOW(),NOW())");
    // Bestehende SN-Verknüpfungen (ohne Mandant wie online): mit SN-ID sowie eine ältere nur über die SN-Nummer.
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES
        ('shippingnet',NULL,'5002',23,'SN-5002',1,NOW(),NOW()), ('shippingnet',NULL,NULL,26,'SN-5009',1,NOW(),NOW())");
    // Verknüpfung an einer Niederlassung für eine Zeile ohne Umsatz seit 2022 (Nutzerentscheidung 23.11.2026: verknüpfte immer übernehmen).
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,customer_address_id,source_customer_number,is_active,created_at,updated_at) VALUES
        ('shippingnet',NULL,'5006',22,101,'SN-5006',1,NOW(),NOW())");
    $masterState = static function () use ($pdo): string {
        $parts = [];
        foreach (['customers', 'customer_addresses', 'customer_contacts', 'customer_external_ids', 'customer_tenant_relations'] as $table) {
            $parts[$table] = $pdo->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll();
        }
        return hash('sha256', (string)json_encode($parts));
    };
    $before = $masterState();

    // Translogica-Bestand im Pool: darf durch Shipping.net-Läufe nicht als entfernt markiert werden.
    $tl = new class(new PDO('sqlite::memory:')) extends TranslogicaPoolSource {
        public function addresses(): array { return [['cfg_company_id' => '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96', 'address_id' => 'AAAAAAAA-0000-0000-0000-000000000001',
            'tl_no' => '210594', 'name1' => 'Karl Bachl', 'street' => 'Weg 1', 'zip' => '4782', 'city' => 'Sankt Florian', 'country' => 'AT', 'uid' => 'ATU11111111',
            'allocation_type' => 0, 'fibu_locked' => 0, 'invoices' => 3, 'orders' => 1]]; }
        public function contacts(): array { return []; }
    };
    $pool = new CustomerSourcePool($pdo);
    $pool->sync($tl->addresses(), [], new DateTimeImmutable('2026-11-23 00:30:00'));

    $headers = array_merge(ShippingnetAddressCsv::HEADERS, ['VATID', 'HasSalesVolumeSince2022']);
    $csv = static function (array $rows, ?array $head = null) use ($headers): string {
        $head ??= $headers;
        $lines = [implode(';', $head)];
        foreach ($rows as $row) {
            if (is_string($row)) { $lines[] = $row; continue; }
            $values = [];
            foreach ($head as $h) $values[] = '"'.str_replace('"', '""', (string)($row[$h] ?? '')).'"';
            $lines[] = implode(';', $values);
        }
        return implode("\r\n", $lines)."\r\n";
    };
    $sn = static fn(string $id, string $number, array $x = []): array => $x + ['ID' => $id, 'BusinessPartnerNumber' => $number, 'InternalName' => 'Intern '.$id,
        'AddressName1' => 'Firma '.$id, 'AddressName2' => '', 'AddressLine1' => 'Straße '.$id, 'AddressCountryID' => 'AT', 'AddressPostalCode' => '1010', 'AddressCity' => 'Wien',
        'IsCustomer' => 'true', 'IsSubCarrier' => 'false', 'DebitorPaymentTerms' => '30 Tage netto', 'DebitorAccountNumber' => '210594', 'HasSalesVolumeSince2022' => 'true', 'VATID' => ''];
    $rows = [
        $sn('5001', 'SN-5001', ['VATID' => 'ATU 1111 1111', 'AddressLine1' => 'Weg 1', 'AddressPostalCode' => '4782', 'AddressCity' => 'Sankt Florian am Inn']), // UID → 22, = Hauptadresse
        $sn('5002', 'SN-5002', ['VATID' => 'ATU11111111']),                       // Verknüpfung (ID) vor UID → 23
        $sn('5003', 'SN-5003', ['VATID' => 'ATU33333333']),                       // UID bei zwei Unternehmen → mehrdeutig
        $sn('5004', 'SN-5004', ['VATID' => 'ATU99999999']),                       // UID unbekannt → neu (Paket 4)
        $sn('5005', 'SN-5005'),                                                   // ohne UID → Prüfung
        $sn('5006', 'SN-5006', ['HasSalesVolumeSince2022' => 'false', 'VATID' => 'ATU11111111']), // kein Umsatz seit 2022 → nicht übernommen
        $sn('5007', 'SN-5007', ['AddressName1' => 'WENZEL ILV Lager', 'VATID' => 'ATU11111111']), // Ausschlusspräfix
        $sn('5002', 'SN-5002B', ['VATID' => 'ATU11111111']),                      // doppelte ID → nur erste
        $sn('5008', 'SN-5008', ['VATID' => 'ATU11111111', 'AddressLine1' => 'Logistikpark 12', 'AddressPostalCode' => '4600', 'AddressCity' => 'Wels']), // = NL 101
        $sn('5009', 'SN-5009'),                                                   // ältere Verknüpfung nur über Nummer → 26
        '"kaputt;"5010";x',                                                       // fehlerhafte Zeile
    ];
    $records = iterator_to_array((static function () use ($csv, $rows, $inbox): Generator {
        file_put_contents($inbox.'/direct.csv', $csv($rows));
        yield from ShippingnetAddressCsv::rows($inbox.'/direct.csv');
    })(), false);
    unlink($inbox.'/direct.csv');
    $counts = $pool->syncShippingnet($records, 1, ['WENZEL ILV'], new DateTimeImmutable('2026-11-23 10:00:00'));
    snCheck($counts['addresses'] === 8 && $counts['linked_without_sales'] === 1 && $counts['skipped_no_sales'] === 0 && $counts['skipped_excluded'] === 1 && $counts['skipped_duplicate'] === 1 && $counts['skipped_invalid'] === 1,
        'Umfang: nur true, Ausschluss, Duplikat, fehlerhafte Zeile: '.json_encode($counts));
    $get = static function (string $id) use ($pdo): array {
        $s = $pdo->prepare("SELECT * FROM customer_source_addresses WHERE source = 'shippingnet' AND source_address_id = ?");
        $s->execute([$id]);
        return $s->fetch() ?: [];
    };
    snCheck((int)$get('5001')['customer_id'] === 22 && $get('5001')['assignment_source'] === 'uid' && (int)$get('5001')['tenant_id'] === 1, 'UID-Zuordnung, Mandant aus Einstellung');
    snCheck((int)$get('5002')['customer_id'] === 23 && $get('5002')['assignment_source'] === 'mapping', 'SN-Verknüpfung vor UID');
    snCheck($get('5003')['customer_id'] === null && $get('5003')['assignment_source'] === 'ambiguous', 'Mehrdeutige UID');
    snCheck($get('5004')['customer_id'] === null && $get('5004')['assignment_source'] === 'new', 'Unbekannte UID');
    snCheck($get('5005')['customer_id'] === null && $get('5005')['assignment_source'] === 'no_uid', 'Ohne UID keine Zuordnung (auch nicht über DebitorAccountNumber)');
    snCheck((int)$get('5009')['customer_id'] === 26 && $get('5009')['assignment_source'] === 'mapping', 'Ältere Verknüpfung über SN-Nummer bleibt gültig');
    snCheck($get('5007') === [], 'Ausschluss ohne Verknüpfung nicht im Pool');
    // Bestehende Verknüpfungen werden abgebildet: an Niederlassung → diese Adresse, ohne Adresse → Hauptadresse (Rang vor automatisch).
    snCheck($get('5006') !== [] && $get('5006')['link_target'] === 'address' && (int)$get('5006')['customer_address_id'] === 101 && $get('5006')['link_source'] === 'mapping',
        'Verknüpfte Zeile ohne Umsatz übernommen und an Niederlassung abgebildet');
    snCheck($get('5002')['link_target'] === 'main' && $get('5002')['link_source'] === 'mapping', 'Verknüpfung ohne Adresse → Hauptadresse');
    snCheck($get('5009')['link_target'] === 'main' && $get('5009')['link_source'] === 'mapping', 'Ältere Verknüpfung über Nummer abgebildet');
    snCheck($counts['links_mapping'] === 3, 'Zähler Verknüpfungen: '.json_encode($counts));
    snCheck($get('5001')['source_customer_number'] === 'SN-5001' && $get('5001')['match_code'] === 'Intern 5001' && $get('5001')['uid_key'] === 'ATU11111111'
        && json_decode((string)$get('5001')['payment_json'], true) === ['debitor_payment_terms' => '30 Tage netto'], 'Gespiegelte Werte');
    snCheck($get('5001')['link_target'] === 'main' && $get('5001')['link_source'] === 'auto', 'Automatische Verknüpfung mit Hauptadresse (UID + gleiche Adresse)');
    snCheck($get('5008')['link_target'] === 'address' && (int)$get('5008')['customer_address_id'] === 101, 'Automatische Verknüpfung mit Niederlassung');
    snCheck($masterState() === $before, 'Stamm unverändert');

    // Anzeige im Unternehmen: beide Quellen, SN ohne Rolle/Umsatz, Bezeichnung Shipping.net.
    $links = new CustomerSourceLinks($pdo);
    $customer = $pdo->query('SELECT * FROM customers WHERE id = 22')->fetch();
    $addresses = $pdo->query('SELECT * FROM customer_addresses WHERE customer_id = 22')->fetchAll();
    $view = $links->addressesFor(22, $customer, $addresses, null, true, true);
    $sources = array_count_values(array_column($view['rows'], 'source'));
    snCheck(($sources['translogica'] ?? 0) === 1 && ($sources['shippingnet'] ?? 0) === 3, 'Systemadressen beider Quellen: '.json_encode($sources));
    foreach ($view['rows'] as $row) {
        if ($row['source'] !== 'shippingnet') continue;
        snCheck($row['source_label'] === 'Shipping.net' && $row['roles'] === [] && (float)$row['revenue_eur'] === 0.0 && !$row['is_main'], 'SN-Zeile ohne Rolle/Umsatz');
    }
    snCheck($view['rows'][0]['source'] === 'translogica' && $view['rows'][0]['is_main'], 'TL-Hauptadresse zuerst');
    snCheck($links->addressesFor(22, $customer, $addresses, [2], true, true)['total'] === 0, 'Mandantensichtbarkeit gilt für SN');
    ob_start();
    $pool = $view; $customerId = 22; $canEdit = true; $showAll = true;
    require __DIR__.'/../app/Views/customers/source-addresses.php';
    $html = (string)ob_get_clean();
    $pool = new CustomerSourcePool($pdo);
    snCheck(str_contains($html, 'Shipping.net') && str_contains($html, 'Aus Translogica und Shipping.net') && str_contains($html, 'SN-5008'), 'Block zeigt Quelle Shipping.net');

    // Zuordnen und Übernehmen (Verknüpfung) für eine SN-Systemadresse; manuelle Entscheidung bleibt beim nächsten Lauf.
    $poolId = (int)$get('5008')['id'];
    $links->assign($poolId, 22, '', 7, null);
    snCheck($get('5008')['link_target'] === null && $get('5008')['link_source'] === 'manual', 'Zuordnen „Keine Zuordnung“');
    $links->linkAddress($poolId, 22, 101, 7);
    snCheck($get('5008')['link_target'] === 'address' && (int)$get('5008')['linked_by'] === 7, 'Verknüpfen nach Übernehmen');
    snCheck($links->address($poolId, 22, [1]) !== null && $links->address($poolId, 22, [2]) === null, 'Systemadresse je Mandant sichtbar');
    $pdo->exec("UPDATE customer_source_addresses SET customer_id = 24, assignment_source = 'manual' WHERE source = 'shippingnet' AND source_address_id = '5003'");

    // Automatischer Lauf über den Eingang: junge Datei wartet, Datei wird übernommen und archiviert; fehlende Adressen „Entfernt“.
    $source = new ShippingnetPoolSource($inbox, 60);
    file_put_contents($inbox.'/addresses.20261123.csv', $csv([$rows[0], $rows[1], $rows[2], $rows[8]]));
    snCheck($pool->runShippingnet($source)['status'] === 'idle', 'Zu junge Datei wird nicht gelesen');
    touch($inbox.'/addresses.20261123.csv', time() - 120);
    $result = $pool->runShippingnet($source, new DateTimeImmutable('2026-11-24 10:00:00'));
    snCheck($result['status'] === 'done' && $result['addresses'] === 4 && $result['missing'] === 4, 'Lauf aus dem Eingang: '.json_encode($result));
    snCheck(!is_file($inbox.'/addresses.20261123.csv') && is_file($inbox.'/success/pool-'.$result['run'].'-addresses.20261123.csv'), 'Archiv success/');
    snCheck($get('5004')['missing_since'] !== null && $get('5001')['missing_since'] === null, 'Fehlende SN-Adresse entfernt');
    snCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_source_addresses WHERE source = 'translogica' AND missing_since IS NOT NULL")->fetchColumn() === 0, 'TL-Einträge unberührt');
    snCheck((int)$get('5003')['customer_id'] === 24 && $get('5003')['assignment_source'] === 'manual', 'Manuelle Zuordnung bleibt');
    snCheck($get('5008')['link_source'] === 'manual' && (int)$get('5008')['customer_address_id'] === 101, 'Manuelle Verknüpfung bleibt');
    $run = $pdo->query("SELECT * FROM customer_source_pool_runs WHERE source = 'shippingnet' ORDER BY id DESC LIMIT 1")->fetch();
    snCheck($run['status'] === 'done' && json_decode((string)$run['counts_json'], true)['file'] === 'addresses.20261123.csv', 'Laufprotokoll');
    snCheck($pool->runShippingnet($source)['status'] === 'idle', 'Ohne neue Datei nichts zu tun');

    // Verknüpfung entfällt → Abbildung gelöst (danach automatische Regel); manuelle Entscheidung bleibt vor der Verknüpfung.
    $pdo->exec("UPDATE customer_external_ids SET is_active = 0 WHERE source = 'shippingnet' AND external_address_id = '5002'");
    $pdo->exec("UPDATE customer_source_addresses SET link_target = NULL, link_source = 'manual' WHERE source = 'shippingnet' AND source_address_id = '5001'");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES ('shippingnet',NULL,'5001',22,'SN-5001',1,NOW(),NOW())");
    $before = $masterState(); // Vergleichsstand nach der Testvorbereitung; der Lauf selbst darf den Stamm nicht ändern.
    file_put_contents($inbox.'/a2.csv', $csv([$rows[0], $rows[1], $rows[2], $rows[8]]));
    touch($inbox.'/a2.csv', time() - 120);
    $result = $pool->runShippingnet($source, new DateTimeImmutable('2026-11-24 11:00:00'));
    snCheck($result['links_mapping_removed'] === 1 && (int)$get('5002')['customer_id'] === 22 && $get('5002')['link_source'] !== 'mapping', 'Verknüpfung entfallen: '.json_encode($result));
    snCheck($get('5001')['link_source'] === 'manual' && $get('5001')['link_target'] === null, 'Manuelle Entscheidung vor Verknüpfung');

    // Geänderte Quelle → „Geändert“ bei verknüpfter Adresse.
    file_put_contents($inbox.'/b.csv', $csv([$rows[0], $rows[1], $rows[2], $sn('5008', 'SN-5008', ['VATID' => 'ATU11111111', 'AddressLine1' => 'Logistikpark 14', 'AddressPostalCode' => '4600', 'AddressCity' => 'Wels'])]));
    touch($inbox.'/b.csv', time() - 120);
    snCheck($pool->runShippingnet($source, new DateTimeImmutable('2026-11-25 10:00:00'))['changed'] === 1, 'Quelländerung erkannt');
    $changed = array_values(array_filter($links->addressesFor(22, $customer, $addresses, null, false, true)['rows'], static fn(array $r): bool => $r['source_address_id'] === '5008'));
    snCheck($changed[0]['status'] === 'changed' && $changed[0]['status_detail'] === 'in Shipping.net seit 25.11.2026', 'Status „Geändert“ mit Quelle');

    // Datei ohne Umsatzspalte → abgelehnt, nach error/, Pool unverändert.
    $poolBefore = $pdo->query("SELECT COUNT(*), SUM(missing_since IS NULL) FROM customer_source_addresses")->fetch(PDO::FETCH_NUM);
    file_put_contents($inbox.'/c.csv', $csv([$rows[0]], ShippingnetAddressCsv::HEADERS));
    touch($inbox.'/c.csv', time() - 120);
    $failed = $pool->runShippingnet($source);
    snCheck($failed['status'] === 'failed' && str_contains($failed['error'], 'HasSalesVolumeSince2022') && is_file($inbox.'/error/pool-'.$failed['run'].'-c.csv'), 'Ohne Umsatzspalte abgelehnt');
    snCheck($pdo->query("SELECT COUNT(*), SUM(missing_since IS NULL) FROM customer_source_addresses")->fetch(PDO::FETCH_NUM) === $poolBefore, 'Pool nach Fehler unverändert');

    // Ohne Mandanten-Einstellung: Datei bleibt liegen.
    $pdo->exec("UPDATE offer_settings SET setting_value = '0' WHERE setting_key = 'shippingnet_pool_tenant_id'");
    file_put_contents($inbox.'/d.csv', $csv([$rows[0]]));
    touch($inbox.'/d.csv', time() - 120);
    snCheck($pool->runShippingnet($source)['reason'] === 'no_tenant' && is_file($inbox.'/d.csv'), 'Ohne Mandant keine Übernahme');
    snCheck($masterState() === $before, 'Stamm nach allen Läufen unverändert');

    // Schreibender SN-Abgleich abgeschaltet: Lauf, Einzelentscheidung, Einreihen, Automatik.
    $import = new ShippingnetAddressImportService($pdo, $inbox);
    foreach ([fn() => $import->run('d.csv', 1), fn() => $import->resolve(1, 2, ['action' => 'assign'], 1),
        fn() => (new ShippingnetAddressQueue($pdo, $inbox.'/queue', $inbox))->enqueue('import', 'd.csv', 1),
        fn() => (new App\Services\ShippingnetDecisionService($pdo))->apply([], 1), fn() => (new App\Services\ShippingnetAddressFieldService($pdo))->apply([], 1)] as $i => $call) {
        try { $call(); snCheck(false, 'Schreibweg '.$i.' nicht abgeschaltet'); }
        catch (RuntimeException $e) { snCheck($e->getMessage() === ShippingnetAddressWriteGate::MESSAGE, 'Schreibweg '.$i.': '.$e->getMessage()); }
    }
    snCheck((new ShippingnetAddressQueue($pdo, $inbox.'/queue', $inbox))->enqueueIncoming()['status'] === 'disabled', 'Automatischer Abgleich abgeschaltet');
    snCheck(is_file($inbox.'/d.csv'), 'Abgeschalteter Abgleich verschiebt keine Datei');
    snCheck($masterState() === $before, 'Stamm nach abgewiesenen Schreibversuchen unverändert');

    echo "customer_source_shippingnet_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
    exec('rm -rf '.escapeshellarg($inbox));
}
