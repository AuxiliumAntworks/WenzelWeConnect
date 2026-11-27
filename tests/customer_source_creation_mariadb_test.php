<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Adresspool Paket 4a (Konzept _docs/adresspool-konzept.md, Entscheidungen 2, 3, 8, 14, 19, 20, 22, P4-1 bis P4-5):
// Neuanlage aus dem Pool (Schalter, VIES-Warten, VIES-Hauptadresse und -Name, ungültige UID, ohne UID je Quellnummer,
// Zahlung je Mandant, Mandantenbeziehungen), Erhalt der Zuordnung im Folgelauf, Sperre für Angebote und Freigabe –
// gegen eine isolierte MariaDB mit produktiver Tabellenstruktur.
use App\Services\CustomerSourceCreation;
use App\Services\CustomerSourcePool;
use App\Services\CustomerSourceReview;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
function cCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function addr(string $letter): string { return str_repeat($letter, 8).'-0000-0000-0000-000000000001'; }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
cCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
cCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
cCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_source_creation_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1),(3,'wecombi','WeCombi',1)");
    App\Services\VatCheckSchemaService::ensure($pdo);
    foreach (['518_translogica_sync_preview.sql', '520_translogica_vies_queue.sql', '527_translogica_import_foundation.sql', '530_customer_source_pool.sql', '532_customer_source_links.sql', '534_customer_source_creation.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    $pdo->exec("CREATE TABLE change_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
        entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL,
        ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL,
        reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout(id,enabled) VALUES(1,1)");
    $pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,created_at,updated_at) VALUES('customer_number_next','15852','number','Nächste Kundennummer',NOW(),NOW()),('customer_number_format','K{number:5}','text','Format',NOW(),NOW())");
    cCheck((string)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='customer_source_create_enabled'")->fetchColumn() === '0', 'Schalter mit Startwert aus');
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code,customer_type_code,created_at,updated_at) VALUES
        (22,'K00022','Bestand GmbH','Bestand GmbH','ATU11111111','Weg 1','1010','Wien','AT','company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES
        ('ATU30000001','translogica',1,1,'NEU EINS GMBH','Neuweg 1\nAT-1010 Wien',NOW()),
        ('ATU30000002','translogica',1,0,'','',NOW()),
        ('DE300000003','translogica',1,1,'---','',NOW())");
    $before = $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();

    $tl = new class(new PDO('sqlite::memory:')) extends App\Services\TranslogicaPoolSource {
        public array $a = [];
        public function addresses(): array { return $this->a; }
        public function contacts(): array { return []; }
    };
    $row = static fn(string $company, string $address, array $x): array => $x + ['cfg_company_id' => $company, 'address_id' => $address, 'tl_no' => '300001', 'match_code' => 'MC',
        'name1' => 'Neu Eins GmbH', 'name2' => null, 'street' => 'Neuweg 1', 'zip' => '1010', 'city' => 'Wien', 'country' => 'AT', 'uid' => 'ATU30000001', 'allocation_type' => 0, 'fibu_locked' => 1,
        'invoices' => 0, 'last_invoice' => null, 'orders' => 0, 'pay_title' => null, 'pay_net_days' => null];
    $pay = ['pay_title' => '30 Tage 2 % Skonto 10 Tage', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0, 'pay_days_after_month' => 0,
        'pay_d1_days' => 10, 'pay_d1_rate' => 2, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $tl->a = [
        $row(WZ, addr('A'), ['fibu_locked' => 0, 'invoices' => 4, 'street' => 'NEUWEG 1'] + $pay),            // gültige UID, VIES-Adresse
        $row(GM, addr('B'), ['street' => 'Lager 5', 'city' => 'Linz', 'zip' => '4020', 'tl_no' => '900001']), // gleiche UID, zweiter Mandant
        $row(WZ, addr('C'), ['uid' => 'ATU30000002', 'tl_no' => '300002', 'name1' => 'Ungültig KG', 'invoices' => 1]),  // UID ungültig
        $row(WZ, addr('D'), ['uid' => 'DE300000003', 'tl_no' => '300003', 'name1' => 'Deutsch GmbH', 'street' => 'Hauptstr. 3', 'zip' => '80331', 'city' => 'München', 'country' => 'DE']), // DE: ohne VIES-Adresse, unklar
        $row(WZ, addr('E'), ['uid' => 'ATU30000005', 'tl_no' => '300005', 'name1' => 'Warten GmbH']),      // noch ohne VIES-Ergebnis
        $row(WZ, addr('F'), ['uid' => '', 'tl_no' => '300006', 'name1' => 'Ohne UID 1', 'invoices' => 2]), // ohne UID, zwei Adressen derselben Nummer
        $row(WZ, addr('G'), ['uid' => '', 'tl_no' => '300006', 'name1' => 'Ohne UID 1 Lager', 'street' => 'Lagerweg 2']),
        $row(WZ, addr('H'), ['uid' => '', 'tl_no' => '300007', 'name1' => 'Ohne UID 2']),
        $row(WZ, addr('K'), ['uid' => 'ATU11111111', 'tl_no' => '300008', 'name1' => 'Bestand GmbH']), // vorhandene UID → Zuordnung, keine Anlage
    ];
    $pool = new CustomerSourcePool($pdo);
    $tz = new DateTimeZone('Europe/Vienna');
    $res = $pool->runIfDue(static fn(): App\Services\TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-23 00:40:00', $tz));
    cCheck($res['status'] === 'done' && $res['unassigned_new'] === 5 && $res['unassigned_no_uid'] === 3, 'Pool-Lauf: '.json_encode($res));

    $creation = new CustomerSourceCreation($pdo);
    $off = $creation->runIfEnabled();
    cCheck($off['reason'] === 'disabled' && $off['enqueued'] === 1 && $off['waiting_vies'] === 1 && (string)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn() === (string)$before,
        'Ohne Schalter keine Anlage, aber fehlende UID für die Vorschau in VIES eingereiht: '.json_encode($off));
    $preview = $creation->process(100, true);
    cCheck($preview['status'] === 'preview' && count($preview['planned']) === 5 && $preview['waiting_vies'] === 1, 'Vorschau: '.json_encode(array_map(static fn($p) => [$p['key'], $p['name']], $preview['planned'])).' '.json_encode($preview));
    cCheck((string)$pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn() === (string)$before && (string)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='customer_number_next'")->fetchColumn() === '15852', 'Vorschau schreibt nichts');

    $pdo->exec("UPDATE offer_settings SET setting_value='1' WHERE setting_key='customer_source_create_enabled'");
    $run = $creation->runIfEnabled(3);
    cCheck($run['status'] === 'processed' && $run['created'] === 3 && $run['failed'] === 0 && $run['enqueued'] === 0, 'Erster Lauf mit Grenze 3: '.json_encode($run));
    cCheck((string)$pdo->query("SELECT status FROM translogica_vies_queue WHERE uid='ATU30000005'")->fetchColumn() === 'pending', 'UID ohne Ergebnis eingereiht (VIES ausstehend)');
    $run = $creation->runIfEnabled();
    cCheck($run['created'] === 2 && $run['enqueued'] === 0 && $run['waiting_vies'] === 1, 'Zweiter Lauf: '.json_encode($run));
    cCheck($creation->runIfEnabled()['created'] === 0, 'Dritter Lauf legt nichts doppelt an');

    $byUid = static function (string $u) use ($pdo): array { $s = $pdo->prepare('SELECT * FROM customers WHERE uid_number=?'); $s->execute([$u]); return $s->fetchAll(); };
    $neu = $byUid('ATU30000001');
    cCheck(count($neu) === 1 && $neu[0]['name'] === 'Neu Eins GmbH' && $neu[0]['street'] === 'NEUWEG 1' && $neu[0]['zip'] === '1010' && $neu[0]['source'] === 'import'
        && $neu[0]['source_review_reason'] === null && (int)$neu[0]['source_match_open'] === 0 && str_starts_with((string)$neu[0]['main_customer_number'], 'K158'), 'Gültige UID: VIES-Name nur Groß-/Kleinschreibung anders → Quellname, Hauptadresse (Schreibweise Quelle), keine Prüfung: '.json_encode($neu));
    $neuId = (int)$neu[0]['id'];
    $rel = $pdo->query('SELECT tenant_id, payment_terms_days FROM customer_tenant_relations WHERE customer_id='.$neuId.' ORDER BY tenant_id')->fetchAll();
    cCheck(count($rel) === 2 && (int)$rel[0]['tenant_id'] === 1 && (int)$rel[0]['payment_terms_days'] === 30 && (int)$rel[1]['tenant_id'] === 2 && $rel[1]['payment_terms_days'] === null, 'Beziehungen Wenzel (Zahlung TL) und GlobalMind: '.json_encode($rel));
    cCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_tenant_discount_tiers WHERE tenant_id=1 AND customer_id=$neuId AND days=10")->fetchColumn() === 1, 'Skonto aus TL übernommen');
    cCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_source_addresses WHERE customer_id=$neuId AND assignment_source='created'")->fetchColumn() === 2, 'Beide Pooladressen (zwei Mandanten) zugeordnet');
    cCheck((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses WHERE customer_id='.$neuId)->fetchColumn() === 0 && (int)$pdo->query('SELECT COUNT(*) FROM customer_contacts')->fetchColumn() === 0, 'Keine Niederlassungen und Ansprechpartner angelegt (Systemadressen)');

    $invalid = $byUid('ATU30000002');
    cCheck(count($invalid) === 1 && $invalid[0]['name'] === 'Ungültig KG' && $invalid[0]['source_review_reason'] === 'UID laut VIES ungültig', 'Ungültige UID: Quellname, Prüfung erforderlich');
    $de = $byUid('DE300000003');
    cCheck(count($de) === 1 && $de[0]['name'] === 'Deutsch GmbH' && $de[0]['street'] === 'Hauptstr. 3' && $de[0]['source_review_reason'] === null && (int)$de[0]['source_match_open'] === 0, 'DE ohne VIES-Adresse: Pooladresse, eine Adresse = eindeutig, nicht gesperrt');
    $noUid = $pdo->query("SELECT * FROM customers WHERE name LIKE 'Ohne UID%' ORDER BY id")->fetchAll();
    cCheck(count($noUid) === 2 && $noUid[0]['name'] === 'Ohne UID 1' && $noUid[0]['street'] === 'Neuweg 1' && $noUid[0]['source_review_reason'] === 'Ohne UID angelegt' && $noUid[0]['uid_number'] === null, 'Ohne UID: je TL-Nummer ein Unternehmen, Bezugsadresse mit Rechnungen');
    cCheck((int)$pdo->query('SELECT COUNT(*) FROM customer_source_addresses WHERE customer_id='.(int)$noUid[0]['id'])->fetchColumn() === 2, 'Beide Adressen derselben TL-Nummer am selben Unternehmen');
    cCheck($pdo->query("SELECT link_target FROM customer_source_addresses WHERE source_address_id='".addr('F')."'")->fetchColumn() === 'main', 'Bezugsadresse ohne VIES-Adresse als Hauptadresse verknüpft');
    cCheck($byUid('ATU30000005') === [], 'Ohne VIES-Ergebnis noch nicht angelegt');

    // Folgelauf des Pools: Zuordnungen bleiben (auch ohne UID), VIES-Hauptadresse wird verknüpft, vorhandene UID zugeordnet.
    $res = $pool->runIfDue(static fn(): App\Services\TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-24 00:40:00', $tz));
    cCheck($res['status'] === 'done' && $res['assigned_created'] === 7 && $res['assigned_uid'] === 1 && $res['unassigned_new'] === 1 && $res['unassigned_no_uid'] === 0, 'Folgelauf: '.json_encode($res));
    cCheck((int)$pdo->query("SELECT customer_id FROM customer_source_addresses WHERE source_address_id='".addr('F')."'")->fetchColumn() === (int)$noUid[0]['id'], 'Ohne-UID-Zuordnung bleibt');
    cCheck($pdo->query("SELECT link_target FROM customer_source_addresses WHERE tenant_id=1 AND source_address_id='".addr('A')."'")->fetchColumn() === 'main', 'VIES-Hauptadresse im Folgelauf verknüpft');

    // Sperre für Angebote, Kennzeichen, Freigabe (P4-1/P4-2).
    $review = new CustomerSourceReview($pdo);
    $blocked = $review->blocked([$neuId, (int)$invalid[0]['id'], (int)$de[0]['id'], (int)$noUid[0]['id'], (int)$noUid[1]['id'], 22]);
    cCheck(array_keys($blocked) === [(int)$invalid[0]['id'], (int)$noUid[0]['id'], (int)$noUid[1]['id']], 'Gesperrt: ungültige UID und ohne UID: '.json_encode($blocked));
    $threw = '';
    try { $review->assertOfferAllowed((int)$noUid[0]['id']); } catch (App\Services\OfferCreationTemplateException $e) { $threw = $e->getMessage(); }
    cCheck(str_starts_with($threw, CustomerSourceReview::OFFER_MESSAGE_PREFIX) && str_contains($threw, 'Ohne UID angelegt'), 'Angebot anlegen gesperrt mit Feldmeldung');
    $review->assertOfferAllowed($neuId);
    $items = $review->decorateOfferSearch([['id' => (int)$noUid[0]['id'], 'address_quality_warning' => ''], ['id' => $neuId, 'address_quality_warning' => 'ACHTUNG Adresse prüfen: x']]);
    cCheck(str_starts_with($items[0]['address_quality_warning'], 'Prüfung erforderlich') && $items[1]['address_quality_warning'] === 'ACHTUNG Adresse prüfen: x', 'Kennzeichen in der Angebots-Livesuche');
    $html = (new App\Views\ViewRenderer())->render('customers/source-review', ['customerId' => (int)$noUid[0]['id'], 'canEdit' => true, 'pdo' => $pdo]);
    cCheck(str_contains($html, 'Prüfung erforderlich') && str_contains($html, 'Translogica · Wenzel · 300006') && str_contains($html, 'review-done'), 'Hinweis mit Herkunft und Button');
    cCheck(!str_contains((new App\Views\ViewRenderer())->render('customers/source-review', ['customerId' => (int)$noUid[0]['id'], 'canEdit' => false, 'pdo' => $pdo]), '<form'), 'Ohne Bearbeitungsrecht kein Button');
    cCheck((new App\Views\ViewRenderer())->render('customers/source-review', ['customerId' => $neuId, 'canEdit' => true, 'pdo' => $pdo]) === '', 'Kein Hinweis ohne Prüfgrund');
    cCheck($review->complete((int)$noUid[0]['id'], 7) && !$review->complete((int)$noUid[0]['id'], 7), 'Prüfung abgeschlossen (einmalig)');
    $done = $pdo->query('SELECT source_review_done_by, source_review_done_at FROM customers WHERE id='.(int)$noUid[0]['id'])->fetch();
    cCheck((int)$done['source_review_done_by'] === 7 && $done['source_review_done_at'] !== null && !isset($review->blocked([(int)$noUid[0]['id']])[(int)$noUid[0]['id']]), 'Freigabe protokolliert und wirksam');
    // Gültige UID gibt automatisch frei.
    $pdo->exec("UPDATE customers SET uid_number='ATU30000009' WHERE id=".(int)$noUid[1]['id']);
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES('ATU30000009','manual',1,1,'X','',NOW())");
    cCheck($review->blocked([(int)$noUid[1]['id']]) === [], 'Gültige UID gibt automatisch frei');
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES('ATU30000009','manual',1,0,'','',NOW())");
    cCheck(isset($review->blocked([(int)$noUid[1]['id']])[(int)$noUid[1]['id']]), 'Zuletzt ungültige UID sperrt wieder');

    // VIES-Ergebnis trifft ein → nächster Lauf legt an.
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES('ATU30000005','translogica',1,1,'Warten Handels GmbH','Wartegasse 1\nAT-8010 Graz',NOW())");
    $run = $creation->runIfEnabled();
    $wait = $byUid('ATU30000005');
    cCheck($run['created'] === 1 && count($wait) === 1 && $wait[0]['city'] === 'Graz' && $wait[0]['name'] === 'Warten Handels GmbH', 'Nach VIES-Antwort angelegt mit VIES-Adresse und abweichendem VIES-Registernamen');
    cCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='customers' AND event_type LIKE '%created%' OR (table_name='customers' AND record_id IS NOT NULL)")->fetchColumn() > 0, 'Anlage im Änderungsprotokoll');
    echo "customer_source_creation_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
