<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Adresspool Paket 3 (Designfreigabe 23.11.2026, P3-2 bis P3-7): automatische Verknüpfung (UID + gleiche Adresse bzw. gleiche
// E-Mail), Anzeige mit Rolle/Status/Umsatz, Übernehmen (Vorbefüllung + Verknüpfung), Zuordnen und Mandantensichtbarkeit –
// gegen eine isolierte MariaDB mit produktiver Tabellenstruktur und simulierter TL-Quelle.
use App\Services\CustomerSourceLinks;
use App\Services\CustomerSourcePool;
use App\Services\TranslogicaPoolSource;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
function linkCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function addr(string $letter): string { return str_repeat($letter, 8).'-0000-0000-0000-000000000001'; }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
linkCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
linkCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
linkCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_source_links_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    foreach (require __DIR__.'/fixtures_revenue_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    foreach (['518_translogica_sync_preview.sql', '527_translogica_import_foundation.sql', '528_translogica_revenue.sql', '530_customer_source_pool.sql', '532_customer_source_links.sql'] as $file) {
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
        (22,'K00022','Karl Bachl Ges.m.b.H.','Karl Bachl Ges.m.b.H.','ATU11111111','Weg 1','4782','Sankt Florian am Inn','AT','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,label,name,street,zip,city,country_code,created_at,updated_at) VALUES
        (101,22,'branch','Lager Wels','Bachl Wels','Logistikpark 12','4600','Wels','AT',NOW(),NOW()),
        (102,22,'branch','Doppelt 1','','Hafenstraße 5','4020','Linz','AT',NOW(),NOW()),
        (103,22,'branch','Doppelt 2','','Hafenstr. 5','4020','Linz','AT',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,salutation,first_name,last_name,email,email_2,status,created_at,updated_at) VALUES
        (201,22,'herr','Karl','Bachl','k@example.invalid',NULL,'active',NOW(),NOW()),
        (202,22,'frau','Doris','Eins','dup@example.invalid',NULL,'active',NOW(),NOW()),
        (203,22,'frau','Doris','Zwei','other@example.invalid','DUP@example.invalid','active',NOW(),NOW()),
        (204,22,'herr','Alt','Archiv','arch@example.invalid',NULL,'archived',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES
        ('translogica',1,'".addr('A')."',22,'210594',1,NOW(),NOW()), ('translogica',1,'".addr('J')."',22,'210594',1,NOW(),NOW())");
    $masterState = static function () use ($pdo): string {
        $parts = [];
        foreach (['customers', 'customer_addresses', 'customer_contacts', 'customer_external_ids'] as $table) {
            $parts[$table] = $pdo->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll();
        }
        return hash('sha256', (string)json_encode($parts));
    };
    $before = $masterState();

    $tl = new class(new PDO('sqlite::memory:')) extends TranslogicaPoolSource {
        public array $a = []; public array $c = [];
        public function addresses(): array { return $this->a; }
        public function contacts(): array { return $this->c; }
    };
    $row = static fn(string $company, string $address, array $x): array => $x + ['cfg_company_id' => $company, 'address_id' => $address, 'tl_no' => '210594', 'match_code' => 'MC',
        'name1' => 'Karl Bachl', 'name2' => null, 'street' => 'Weg 1', 'zip' => '4782', 'city' => 'Sankt Florian', 'country' => 'AT', 'uid' => 'ATU11111111', 'allocation_type' => 0, 'fibu_locked' => 1,
        'invoices' => 0, 'last_invoice' => null, 'orders' => 0, 'pay_title' => null, 'pay_net_days' => null];
    $tl->a = [
        $row(WZ, addr('A'), ['fibu_locked' => 0, 'invoices' => 5, 'orders' => 2]),                                   // TL-Hauptadresse = WC-Hauptadresse
        $row(WZ, addr('H'), ['uid' => 'ATU 1111 1111', 'street' => 'Logistikpark  12', 'zip' => '4600', 'city' => 'Wels', 'invoices' => 1]), // = Niederlassung 101
        $row(WZ, addr('I'), ['street' => 'Industriestraße 9', 'zip' => '4020', 'city' => 'Linz', 'name1' => 'Bachl Linz', 'name2' => 'Lager']),  // keine passende Adresse
        $row(WZ, addr('J'), ['uid' => '']),                                                                             // ohne UID: nie automatisch
        $row(WZ, addr('K'), ['street' => 'Hafenstrasse 5', 'zip' => '4020', 'city' => 'Linz']),                         // passt auf zwei Adressen
        $row(GM, addr('L'), ['tl_no' => '900001', 'street' => 'Weg 1']),                                                // anderer Mandant
    ];
    $contact = static fn(string $id, string $address, array $x): array => $x + ['contact_id' => $id, 'address_id' => $address, 'first_name' => 'Vor', 'last_name' => 'Nach',
        'email' => null, 'phone' => null, 'mobile' => null, 'phone_private' => null, 'responsible_for' => null, 'salutation' => 'Herr', 'title' => null, 'language_culture' => 'de-AT',
        'is_primary' => 0, 'is_invoice_contact' => 0, 'is_dunning_contact' => 0, 'is_cmr_contact' => 0, 'is_payment_advice_contact' => 0];
    $tl->c = [
        $contact('C0000000-0000-0000-0000-000000000001', addr('A'), ['first_name' => 'Karl', 'last_name' => 'Bachl', 'email' => 'K@Example.invalid', 'is_primary' => 1]),
        $contact('C0000000-0000-0000-0000-000000000003', addr('A'), ['email' => 'dup@example.invalid']),
        $contact('C0000000-0000-0000-0000-000000000004', addr('H'), ['first_name' => 'Nina', 'last_name' => 'Neu', 'email' => 'new@example.invalid', 'phone' => '+43 7242 1234',
            'salutation' => 'Frau', 'is_invoice_contact' => 1]),
        $contact('C0000000-0000-0000-0000-000000000005', addr('A'), ['email' => 'arch@example.invalid']),
    ];
    $pool = new CustomerSourcePool($pdo);
    $links = new CustomerSourceLinks($pdo);
    linkCheck($links->ready(), 'Migration 532 erkannt');
    $tz = new DateTimeZone('Europe/Vienna');
    $get = static function (string $address, int $tenant = 1) use ($pdo): array {
        $s = $pdo->prepare("SELECT * FROM customer_source_addresses WHERE source='translogica' AND tenant_id=? AND source_address_id=?");
        $s->execute([$tenant, $address]);
        return $s->fetch() ?: [];
    };
    $getContact = static function (string $id) use ($pdo): array {
        $s = $pdo->prepare("SELECT * FROM customer_source_contacts WHERE source_contact_id=?");
        $s->execute([$id]);
        return $s->fetch() ?: [];
    };

    $res = $pool->runIfDue(static fn(): TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-23 00:40:00', $tz));
    linkCheck($res['status'] === 'done', 'Lauf: '.json_encode($res));
    // L (GlobalMind): gleiche UID und Adresse beim selben Unternehmen → ebenfalls Hauptadresse (je Mandant eigene Zeile).
    // Nutzerentscheidung 23.11.2026 (Paket 2): bestehende TL-Verknüpfungen A und J werden über die Verknüpfung abgebildet (vor „automatisch“).
    linkCheck($res['links_auto'] === 2 && $res['links_mapping'] === 2 && $res['contact_links_auto'] === 1, 'Automatische Verknüpfungen: '.json_encode($res));
    linkCheck($get(addr('L'), 2)['link_target'] === 'main', 'Anderer Mandant: eigene Verknüpfung');
    $a = $get(addr('A'));
    linkCheck($a['link_target'] === 'main' && $a['link_source'] === 'mapping' && $a['linked_hash'] === $a['content_hash'], 'Hauptadresse über bestehende Verknüpfung');
    $h = $get(addr('H'));
    linkCheck($h['link_target'] === 'address' && (int)$h['customer_address_id'] === 101, 'Niederlassung automatisch verknüpft (UID + Adresse, Schreibweise ausgeglichen)');
    linkCheck($get(addr('I'))['link_target'] === null, 'Abweichende Adresse bleibt offen');
    linkCheck($get(addr('J'))['link_target'] === 'main' && $get(addr('J'))['link_source'] === 'mapping' && (int)$get(addr('J'))['customer_id'] === 22, 'Ohne UID nur über bestehende Verknüpfung (ohne Adresse → Hauptadresse)');
    linkCheck($get(addr('K'))['link_target'] === null, 'Mehrdeutige Adresse bleibt offen');
    linkCheck((int)$getContact('C0000000-0000-0000-0000-000000000001')['customer_contact_id'] === 201, 'Ansprechpartner über gleiche E-Mail (Groß-/Kleinschreibung) verknüpft');
    linkCheck($getContact('C0000000-0000-0000-0000-000000000003')['customer_contact_id'] === null, 'E-Mail bei zwei Ansprechpartnern (auch E-Mail 2): offen');
    linkCheck($getContact('C0000000-0000-0000-0000-000000000005')['customer_contact_id'] === null, 'Archivierter Ansprechpartner wird nicht verknüpft');
    linkCheck($masterState() === $before, 'Stamm unverändert');
    linkCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name IN ('customer_source_addresses','customer_source_contacts')")->fetchColumn() === 0, 'Lauf nicht im Änderungsprotokoll');

    // Anzeige im Unternehmen.
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $pdo->exec("INSERT INTO revenue_facts(tenant_id,source,external_revenue_id,external_address_id,period_month,revenue,import_file_id,row_hash,created_at,updated_at) VALUES
        (1,'translogica','A-2023','".strtolower(addr('A'))."','2023-05-01',1234.40,1,'h1',NOW(),NOW()),
        (1,'translogica','A-2021','".addr('A')."','2021-05-01',999,1,'h2',NOW(),NOW()),
        (2,'translogica','A-GM','".addr('A')."','2024-05-01',50,1,'h3',NOW(),NOW())");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $customer = $pdo->query('SELECT * FROM customers WHERE id=22')->fetch();
    $addresses = $pdo->query('SELECT * FROM customer_addresses WHERE customer_id=22')->fetchAll();
    $view = $links->addressesFor(22, $customer, $addresses, null, true, false);
    $byAddress = [];
    foreach ($view['rows'] as $r) $byAddress[$r['source_address_id']] = $r;
    linkCheck($view['total'] === 6 && $view['linked'] === 4, 'Anzeige: '.json_encode(array_map(static fn($r) => [$r['source_address_id'], $r['status']], $view['rows'])));
    linkCheck($view['rows'][0]['source_address_id'] === addr('A') && $byAddress[addr('A')]['roles'] === ['Hauptadresse', 'Rechnungsadresse', 'Auftraggeber'], 'Hauptadresse zuerst mit Rollen');
    linkCheck(abs($byAddress[addr('A')]['revenue_eur'] - 1234.40) < 0.001 && $byAddress[addr('A')]['revenue_orders'] === 1, 'Umsatz seit 2022 je Mandant');
    linkCheck($byAddress[addr('A')]['status'] === 'linked' && $byAddress[addr('H')]['status'] === 'linked' && $byAddress[addr('H')]['target_label'] === 'Niederlassung „Lager Wels“', 'Status übernommen');
    linkCheck($byAddress[addr('I')]['status'] === 'open' && $byAddress[addr('H')]['roles'] === ['Niederlassung', 'Rechnungsadresse'], 'Offen und Rolle Niederlassung');
    linkCheck($byAddress[addr('L')]['tenant_name'] === 'Global Mind' && $byAddress[addr('L')]['revenue_eur'] == 0.0, 'Umsatz je Mandant getrennt');
    $gm = $links->addressesFor(22, $customer, $addresses, [2], true, false);
    linkCheck($gm['total'] === 1 && $gm['rows'][0]['source_address_id'] === addr('L'), 'Mandantenfilter: GlobalMind sieht nur eigene Systemadressen');
    linkCheck($links->address((int)$a['id'], 22, [2]) === null && $links->address((int)$a['id'], 23, null) === null, 'Pooleintrag nur sichtbar für Mandant und Unternehmen');
    $contactsView = $links->contactsFor(22, $pdo->query('SELECT * FROM customer_contacts WHERE customer_id=22')->fetchAll(), null, false);
    linkCheck($contactsView['total'] === 4 && $contactsView['linked'] === 1 && $contactsView['rows'][0]['status'] === 'linked' && $contactsView['rows'][0]['tenant_name'] === 'Wenzel', 'Systemansprechpartner: '.json_encode($contactsView['rows']));
    linkCheck($links->contactsFor(22, [], [2], false)['total'] === 0, 'Systemansprechpartner nur für sichtbare Mandanten');
    $html = (new App\Views\ViewRenderer())->render('customers/source-addresses', ['customerId' => 22, 'pool' => $view, 'canEdit' => true, 'showAll' => false]);
    linkCheck(str_contains($html, 'customer-source/assign?customer_id=22&amp;id='.(int)$a['id']), 'Zuordnen auch bei verknüpfter Hauptadresse');
    linkCheck(str_contains($html, 'Systemadressen') && str_contains($html, '1.234 €') && str_contains($html, 'source_address='.(int)$get(addr('I'))['id']) && str_contains($html, 'Zuordnen'), 'Ansicht Systemadressen');
    $htmlNoRevenue = (new App\Views\ViewRenderer())->render('customers/source-addresses', ['customerId' => 22, 'pool' => $links->addressesFor(22, $customer, $addresses, null, false, false), 'canEdit' => false, 'showAll' => false]);
    linkCheck(!str_contains($htmlNoRevenue, 'Umsatz') && !str_contains($htmlNoRevenue, '€') && !str_contains($htmlNoRevenue, 'Übernehmen'), 'Ohne revenue.view kein Umsatz, ohne customers.edit keine Aktionen');
    $htmlContacts = (new App\Views\ViewRenderer())->render('customers/source-contacts', ['customerId' => 22, 'pool' => $contactsView, 'canEdit' => true, 'showAll' => false]);
    linkCheck(str_contains($htmlContacts, 'Systemansprechpartner') && str_contains($htmlContacts, 'Hauptkontakt') && str_contains($htmlContacts, 'source_contact='), 'Ansicht Systemansprechpartner');

    // Übernehmen: Vorbefüllung und Verknüpfung beim Speichern.
    $poolI = $links->address((int)$get(addr('I'))['id'], 22, [1]);
    $prefill = CustomerSourceLinks::prefillAddress(['address_type' => 'main', 'label' => '', 'name' => '', 'country_code' => 'AT'], $poolI, true);
    linkCheck($prefill['address_type'] === 'branch' && $prefill['name'] === 'Bachl Linz' && $prefill['name_addition'] === 'Lager' && $prefill['street'] === 'Industriestraße 9' && $prefill['zip'] === '4020', 'Vorbefüllung Adresse');
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,label,name,street,zip,city,country_code,created_at,updated_at) VALUES (105,22,'branch','Linz','Bachl Linz','Industriestraße 9','4020','Linz','AT',NOW(),NOW())");
    $links->linkAddress((int)$poolI['id'], 22, 105, 7);
    $i = $get(addr('I'));
    linkCheck($i['link_target'] === 'address' && (int)$i['customer_address_id'] === 105 && $i['link_source'] === 'manual' && (int)$i['linked_by'] === 7, 'Übernommen und verknüpft');
    $poolC4 = $links->contact((int)$getContact('C0000000-0000-0000-0000-000000000004')['id'], 22, null);
    $contactPrefill = $links->prefillContact(['salutation' => '', 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'mobile' => '', 'is_invoice_contact' => 0, 'customer_address_id' => null, 'department' => ''], $poolC4, 22, true);
    linkCheck($contactPrefill['salutation'] === 'frau' && $contactPrefill['last_name'] === 'Neu' && $contactPrefill['email'] === 'new@example.invalid' && (int)$contactPrefill['is_invoice_contact'] === 1
        && (int)$contactPrefill['customer_address_id'] === 101 && str_starts_with((string)$contactPrefill['phone'], '+43'), 'Vorbefüllung Ansprechpartner: '.json_encode($contactPrefill));
    $links->linkContact((int)$poolC4['id'], 22, 202, 7);
    linkCheck((int)$getContact('C0000000-0000-0000-0000-000000000004')['customer_contact_id'] === 202, 'Ansprechpartner verknüpft');

    // Zuordnen: manuelle Entscheidung, auch „keine Zuordnung“, bleibt beim nächsten Lauf.
    $k = $get(addr('K'));
    $links->assign((int)$k['id'], 22, '103', 7, null);
    linkCheck((int)$get(addr('K'))['customer_address_id'] === 103 && $get(addr('K'))['link_source'] === 'manual', 'Zuordnen zu Adresse');
    $threw = false;
    try { $links->assign((int)$k['id'], 22, '999', 7, null); } catch (RuntimeException) { $threw = true; }
    linkCheck($threw, 'Fremde Adresse abgelehnt');
    $links->assign((int)$get(addr('A'))['id'], 22, '', 7, null);
    linkCheck($get(addr('A'))['link_target'] === null && $get(addr('A'))['link_source'] === 'manual', 'Zuordnung gelöst');

    // Nächster Lauf: Quelländerung → „Geändert“, gelöschte Adresse → Verknüpfung entfernt, manuelle Entscheidungen bleiben.
    $tl->a[1]['street'] = 'Logistikpark 14';
    $pdo->exec('DELETE FROM customer_addresses WHERE id=103');
    $res = $pool->runIfDue(static fn(): TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-24 00:40:00', $tz));
    linkCheck($res['status'] === 'done' && $res['links_removed'] === 1 && $res['links_auto'] === 1, 'Zweiter Lauf: '.json_encode($res));
    linkCheck($get(addr('A'))['link_target'] === null && $get(addr('A'))['link_source'] === 'manual', 'Gelöste Zuordnung bleibt gelöst');
    // Verknüpfung auf die gelöschte Adresse 103 wird gelöst; danach ist K eindeutig (nur noch 102) und wird automatisch verknüpft.
    linkCheck((int)$get(addr('K'))['customer_address_id'] === 102 && $get(addr('K'))['link_source'] === 'auto', 'Verknüpfung auf gelöschte Adresse entfernt, danach eindeutig neu');
    $view = $links->addressesFor(22, $customer, $pdo->query('SELECT * FROM customer_addresses WHERE customer_id=22')->fetchAll(), null, true, true);
    $byAddress = [];
    foreach ($view['rows'] as $r) $byAddress[$r['source_address_id']] = $r;
    linkCheck($byAddress[addr('H')]['status'] === 'changed' && $byAddress[addr('I')]['status'] === 'linked', 'Geändert nach Quelländerung');
    $html = (new App\Views\ViewRenderer())->render('customers/source-addresses', ['customerId' => 22, 'pool' => $view, 'canEdit' => true, 'showAll' => true]);
    linkCheck(str_contains($html, 'id=101&amp;source_address='.(int)$get(addr('H'))['id']), 'Übernehmen bei geänderter Niederlassung öffnet die verknüpfte Adresse');
    $tl->a = [];
    $tl->c = [];
    $pool->runIfDue(static fn(): TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-25 00:40:00', $tz));
    $view = $links->addressesFor(22, $customer, $addresses, null, true, true);
    linkCheck(count(array_filter($view['rows'], static fn($r) => $r['status'] === 'removed')) === 6, 'Entfernt, wenn nicht mehr geliefert');
    linkCheck($masterState() !== $before, 'Testdaten (Adresse 105) bewusst ergänzt');
    echo "customer_source_links_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
