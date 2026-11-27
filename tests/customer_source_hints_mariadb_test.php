<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Adresspool Paket 4b (Entscheidungen 1, 9, 16, 23): Hinweis „Hauptadresse weicht von Translogica ab“ (nur Information) und
// „Hauptadresse weicht von VIES ab“ mit „VIES-Adresse übernehmen“ – gegen eine isolierte MariaDB.
use App\Services\CustomerSourceLinks;
use App\Services\CustomerViesAddressHint;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
function hCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function addr(string $letter): string { return str_repeat($letter, 8).'-0000-0000-0000-000000000001'; }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
hCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
hCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$database = 'weconnect_source_hints_test_'.bin2hex(random_bytes(6));
$admin->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo = new App\Core\AuditedPDO($dsn.';dbname='.$database, posix_getpwuid($uid)['name'], '', $options);
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (require __DIR__.'/fixtures_translogica_import_schema.php' as $sql) { $pdo->exec($sql); }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1)");
    App\Services\VatCheckSchemaService::ensure($pdo);
    foreach (['518_translogica_sync_preview.sql', '520_translogica_vies_queue.sql', '527_translogica_import_foundation.sql', '530_customer_source_pool.sql', '532_customer_source_links.sql', '534_customer_source_creation.sql', '535_customer_source_flags.sql', '535_customer_source_flags.sql'] as $file) {
        foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/../_database/migrations/'.$file)) as $sql) { $pdo->exec($sql); }
    }
    $pdo->exec("CREATE TABLE change_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NULL, event_type VARCHAR(120) NOT NULL DEFAULT 'change.updated',
        entity_type VARCHAR(120) NULL, entity_id VARCHAR(190) NULL, table_name VARCHAR(120) NULL, record_id VARCHAR(190) NULL, url VARCHAR(500) NULL, method VARCHAR(12) NULL,
        ip_address VARCHAR(64) NULL, user_agent VARCHAR(500) NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, changed_fields LONGTEXT NULL, meta_data LONGTEXT NULL,
        reverted_by INT UNSIGNED NULL, reverted_at DATETIME NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout(id,enabled) VALUES(1,1)");
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code,region_id,customer_type_code,created_at,updated_at) VALUES
        (22,'K00022','Muster GmbH','Muster GmbH','ATU11111111','Hauptplatz 1','4020','Linz','AT',5,'company',NOW(),NOW()),
        (23,'K00023','Gleich GmbH','Gleich GmbH','ATU22222222','Industriestraße 5','4020','Linz','AT',NULL,'company',NOW(),NOW()),
        (24,'K00024','Deutsch GmbH','Deutsch GmbH','DE333333333','Weg 1','80331','München','DE',NULL,'company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES
        ('ATU11111111','manual',1,1,'MUSTER GMBH','Industriestraße 5\nAT-4020 Linz','2026-11-21 10:00:00'),
        ('ATU22222222','manual',1,1,'GLEICH GMBH','Industriestrasse 5\nAT-4020 Linz','2026-11-21 10:00:00'),
        ('DE333333333','manual',1,1,'DEUTSCH GMBH','',NOW())");

    $tl = new class(new PDO('sqlite::memory:')) extends App\Services\TranslogicaPoolSource {
        public array $a = [];
        public function addresses(): array { return $this->a; }
        public function contacts(): array { return []; }
    };
    $row = static fn(string $address, array $x): array => $x + ['cfg_company_id' => WZ, 'address_id' => $address, 'tl_no' => '210594', 'match_code' => 'MC', 'name1' => 'Muster GmbH', 'name2' => null,
        'street' => 'Industriestraße 5', 'zip' => '4020', 'city' => 'Linz', 'country' => 'AT', 'uid' => 'ATU11111111', 'allocation_type' => 0, 'fibu_locked' => 0, 'invoices' => 3, 'last_invoice' => null, 'orders' => 0,
        'pay_title' => null, 'pay_net_days' => null];
    $tl->a = [$row(addr('A'), []), $row(addr('B'), ['fibu_locked' => 1, 'street' => 'Lager 1']), $row(addr('C'), ['uid' => 'ATU22222222', 'tl_no' => '210600', 'name1' => 'Gleich GmbH'])];
    $res = (new App\Services\CustomerSourcePool($pdo))->runIfDue(static fn(): App\Services\TranslogicaPoolSource => $tl, new DateTimeImmutable('2026-11-23 00:40:00', new DateTimeZone('Europe/Vienna')));
    hCheck($res['status'] === 'done' && $res['assigned_uid'] === 3, 'Pool: '.json_encode($res));

    $links = new CustomerSourceLinks($pdo);
    $customer = $pdo->query('SELECT * FROM customers WHERE id=22')->fetch();
    $view = $links->addressesFor(22, $customer, [], null, false, false);
    hCheck(count($view['tl_main_differs']) === 1 && $view['tl_main_differs'][0]['source_address_id'] === addr('A'), 'TL-Hauptadresse weicht ab (nur die FiBu-Adresse): '.json_encode(array_column($view['tl_main_differs'], 'source_address_id')));
    $gleich = $pdo->query('SELECT * FROM customers WHERE id=23')->fetch();
    hCheck($links->addressesFor(23, $gleich, [], null, false, false)['tl_main_differs'] === [], 'Gleiche Adresse: kein TL-Hinweis');

    $hint = new CustomerViesAddressHint($pdo);
    $h = $hint->hint($customer);
    hCheck($h !== null && $h['target']['street'] === 'Industriestraße 5' && $h['target']['zip'] === '4020', 'VIES-Hinweis mit Zieladresse');
    hCheck($hint->hint($gleich) === null, 'Nur Schreibweise anders (strasse/straße): kein VIES-Hinweis');
    hCheck($hint->hint($pdo->query('SELECT * FROM customers WHERE id=24')->fetch()) === null, 'DE ohne VIES-Adresse: kein Hinweis');

    $html = (new App\Views\ViewRenderer())->render('customers/source-hints', ['customerId' => 22, 'customer' => $customer, 'tlMainDiffers' => $view['tl_main_differs'], 'canEdit' => true, 'pdo' => $pdo]);
    hCheck(str_contains($html, 'Hauptadresse weicht von Translogica ab') && str_contains($html, 'TL-Nr. 210594') && str_contains($html, 'Korrektur in Translogica')
        && str_contains($html, 'Hauptadresse weicht von VIES ab') && str_contains($html, 'VIES-Adresse übernehmen') && str_contains($html, 'name="check_id" value="'.$h['check_id'].'"'), 'Hinweiskarten gerendert');
    hCheck(substr_count($html, '<form') === 1, 'TL-Hinweis ohne Button (Entscheidung 23)');
    hCheck(!str_contains((new App\Views\ViewRenderer())->render('customers/source-hints', ['customerId' => 22, 'customer' => $customer, 'tlMainDiffers' => [], 'canEdit' => false, 'pdo' => $pdo]), '<form'), 'Ohne Bearbeitungsrecht kein Button');
    hCheck((new App\Views\ViewRenderer())->render('customers/source-hints', ['customerId' => 23, 'customer' => $gleich, 'tlMainDiffers' => [], 'canEdit' => true, 'pdo' => $pdo]) === '', 'Ohne Abweichung keine Ausgabe');

    // Listenfilter „Adressabgleich“ (Entscheidung 16): Vorberechnung und Bedingungen.
    $pdo->exec("UPDATE customers SET source_review_reason='Ohne UID angelegt', uid_number=NULL WHERE id=24");
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,uid_number,street,zip,city,country_code,customer_type_code,source_review_reason,created_at,updated_at) VALUES
        (25,'K00025','Frei GmbH','Frei GmbH','ATU 5555 5555','Weg 5','1010','Wien','AT','company','UID laut VIES ungültig',NOW(),NOW()),
        (26,'K00026','Offen GmbH','Offen GmbH',NULL,'Weg 6','1010','Wien','AT','company',NULL,NOW(),NOW())");
    $pdo->exec("UPDATE customers SET source_match_open=1 WHERE id=26");
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES('ATU55555555','manual',1,1,'FREI GMBH','Weg 5\nAT-1010 Wien',NOW())");
    $flags = new App\Services\CustomerSourceFlags($pdo);
    $r = $flags->refreshIfDue(new DateTimeImmutable('2026-11-23 10:00:00', new DateTimeZone('Europe/Vienna')));
    hCheck($r['status'] === 'done' && $r['tl'] === 1 && $r['vies'] === 1, 'Vorberechnung: '.json_encode($r));
    hCheck($flags->refreshIfDue(new DateTimeImmutable('2026-11-23 11:00:00', new DateTimeZone('Europe/Vienna')))['status'] === 'idle'
        && $flags->refreshIfDue(new DateTimeImmutable('2026-11-24 00:50:00', new DateTimeZone('Europe/Vienna')))['status'] === 'done', 'Täglich ab 0:45');
    $match = static function (string $kind, ?array $tenants) use ($pdo): array {
        [$sql, $params] = App\Services\CustomerSourceListFilter::condition($pdo, $kind, $tenants);
        $s = $pdo->prepare('SELECT c.id FROM customers c WHERE '.$sql.' ORDER BY c.id'); $s->execute($params);
        return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
    };
    hCheck($match('review', null) === [24], 'Prüfung erforderlich: ohne UID ja, gültige UID (mit Leerzeichen eingetragen) gibt frei: '.json_encode($match('review', null)));
    hCheck($match('match_open', null) === [26], 'Abgleich offen');
    hCheck($match('tl', null) === [22] && $match('tl', [1]) === [22] && $match('tl', [2]) === [] && $match('tl', []) === [], 'TL-Abweichung je sichtbarem Mandanten');
    hCheck($match('vies', null) === [22], 'VIES-Abweichung');
    hCheck($match('any', [2]) === [22, 24, 26], 'Irgendeine Abweichung: '.json_encode($match('any', [2])));
    hCheck(array_keys(App\Services\CustomerSourceListFilter::options($pdo)) === ['review', 'match_open', 'tl', 'vies', 'any'], 'Auswahlwerte');

    // Übernahme: veraltete Prüfung abgelehnt, aktuelle übernommen, danach kein Hinweis mehr.
    hCheck($hint->adopt(22, $h['check_id'] + 999, 7) === false, 'Veraltete VIES-Prüfung wird nicht übernommen');
    hCheck($hint->adopt(22, $h['check_id'], 7) === true, 'VIES-Adresse übernommen');
    $after = $pdo->query('SELECT * FROM customers WHERE id=22')->fetch();
    hCheck($after['street'] === 'Industriestraße 5' && $after['zip'] === '4020' && $after['city'] === 'Linz' && (int)$after['region_id'] === 5 && (int)$after['updated_by'] === 7, 'Hauptadresse aktualisiert, Bundesland bleibt bei gleichem Land');
    hCheck($hint->hint($after) === null && $hint->adopt(22, $h['check_id'], 7) === false, 'Danach kein Hinweis, keine Doppelübernahme');
    hCheck($links->addressesFor(22, $after, [], null, false, false)['tl_main_differs'] === [], 'TL-Hinweis erledigt sich mit gleicher Adresse');
    hCheck($match('vies', null) === [], 'VIES-Kennzeichen nach Übernahme sofort entfernt');
    hCheck((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='customers'")->fetchColumn() >= 1
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_master_audit WHERE customer_id=22")->fetchColumn() >= 1, 'Übernahme im Änderungsprotokoll und Stammdaten-Audit');
    echo "customer_source_hints_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
