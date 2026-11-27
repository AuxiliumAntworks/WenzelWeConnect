<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Translogica-Import Paket E (Nutzerentscheidungen 19./20.11.2026): Stufen „Ändern“ und „VIES abweichend“ inkl. Wechsel der
// Hauptadresse, Niederlassungen aus TL, Ladedaten mit der Adresse, UID-Prüfliste und Rücknahme (isolierte MariaDB, produktive Struktur).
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
$database = 'weconnect_tl_import_e_test_'.bin2hex(random_bytes(6));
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
    foreach (['518_translogica_sync_preview.sql', '520_translogica_vies_queue.sql', '527_translogica_import_foundation.sql'] as $file) {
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
    $pdo->exec("CREATE TABLE leads(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NULL, customer_address_id INT UNSIGNED NULL) ENGINE=InnoDB");
    App\Core\DatabaseSchema::forget($pdo);
    $now = "NOW(),NOW()";
    // A: VIES zieht, Niederlassung 949 an der VIES-Adresse wird Hauptadresse (wie TL 209367).
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,default_loading_time_from,default_loading_note,created_at,updated_at) VALUES(20,'K00020','CF Austria GmbH','CF Austria GmbH','Industriestraße 1','8600','Bruck an der Mur','AT','ATU64410444','company','07:00:00','Rampe 3',$now)");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,name,street,zip,city,country_code,note,created_at,updated_at) VALUES(949,20,'branch','CF Austria St. Michael','Kärntner Straße 6','8770','St. Michael in Obersteiermark','AT','Aus MSSQL ADDRESS0 als Niederlassung übernommen.',$now)");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,customer_address_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'CF-1',20,949,'209367',1,$now),('shippingnet',NULL,'SN-9',20,949,'16181',1,$now)");
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,customer_address_id,first_name,last_name,email,status,created_at,updated_at) VALUES(201,20,949,'Stefan','Michael','stefan@cf.test','active',$now)");
    $pdo->exec("INSERT INTO leads(customer_id,customer_address_id) VALUES(20,949)");
    // B: Deutschland (keine VIES-Adresse): gleicher Ort → Adresse und Name aus TL; Niederlassung 31 überschreiben, Potsdam neu.
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,created_at,updated_at) VALUES(30,'K00030','Deutsch GmbH','Deutsch GmbH','Alte Str 1','10115','Berlin','DE','DE123456789','company',$now)");
    $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,name,street,zip,city,country_code,created_at,updated_at) VALUES(31,30,'branch','Werk Spandau','Spandauer Weg 1','13581','Berlin','DE',$now)");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,customer_address_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'D-1',30,NULL,'400001',1,$now),('translogica',1,'D-2',30,31,NULL,1,$now)");
    // C: TL-Hauptadresse an anderem Ort → Niederlassung + Rechnungsadresse, TL-Nummer wandert dorthin (Nr. 21/22).
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,created_at,updated_at) VALUES(40,'K00040','Agrar AG','Agrar AG','Ring 1','20095','Hamburg','DE','DE987654321','company',$now)");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,customer_address_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'G-1',40,NULL,'400002',1,$now)");
    // E: UID in WeConnect, TL ohne UID → Prüfliste.
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,created_at,updated_at) VALUES(50,'K00050','Uid Test GmbH','Uid Test GmbH','Weg 5','1010','Wien','AT','ATU50000000','company',$now)");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,customer_address_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'U-1',50,NULL,'400005',1,$now)");
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES
        ('ATU64410444','translogica',1,1,'CF AUSTRIA GMBH','Kärntner Straße 6\nAT-8770 St.Michael/Stmk.',NOW()),
        ('ATU40000003','translogica',1,1,'VIES NEU GMBH','Hauptplatz 1\nAT-8010 Graz',NOW())");

    $row = static fn(array $o): array => $o + ['cfg_company_id' => WZ, 'match_code' => '', 'name2' => '', 'country' => 'AT', 'eu' => 1, 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 5, 'last_invoice' => '2026-11-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0];
    $addresses = [
        $row(['tl_no' => '209367', 'address_id' => 'CF-1', 'match_code' => 'CF STMICHAEL', 'name1' => 'CF Austria GmbH', 'street' => 'Kärntner Straße 6', 'zip' => '8770', 'city' => 'St. Michael in Obersteiermark', 'uid' => 'ATU64410444']),
        $row(['tl_no' => '400001', 'address_id' => 'D-1', 'match_code' => 'DEUTSCH', 'name1' => 'Deutsch GmbH & Co KG', 'street' => 'Neue Straße 5', 'zip' => '10115', 'city' => 'Berlin', 'country' => 'DE', 'uid' => 'DE123456789']),
        $row(['tl_no' => '400001', 'address_id' => 'D-2', 'match_code' => 'DEUTSCH SPANDAU', 'name1' => 'Werk Spandau Neu', 'street' => 'Spandauer Weg 1', 'zip' => '13581', 'city' => 'Berlin', 'country' => 'DE', 'uid' => 'DE123456789', 'fibu_locked' => 1, 'invoices' => 2]),
        $row(['tl_no' => '400001', 'address_id' => 'D-3', 'match_code' => 'DEUTSCH POTSDAM', 'name1' => 'Lager Potsdam', 'street' => 'Havelweg 9', 'zip' => '14467', 'city' => 'Potsdam', 'country' => 'DE', 'uid' => 'DE123456789', 'fibu_locked' => 1, 'invoices' => 1]),
        $row(['tl_no' => '400002', 'address_id' => 'G-1', 'match_code' => 'AGRAR GMUEND', 'name1' => 'Agrar AG', 'street' => 'Werkstraße 7', 'zip' => '24103', 'city' => 'Kiel', 'country' => 'DE', 'uid' => 'DE987654321']),
        $row(['tl_no' => '400003', 'address_id' => 'V-1', 'match_code' => 'VIESNEU', 'name1' => 'Vies Neu GmbH', 'street' => 'Lagerweg 1', 'zip' => '8020', 'city' => 'Graz', 'uid' => 'ATU40000003']),
        $row(['tl_no' => '400004', 'address_id' => 'V-2', 'match_code' => 'VIESNEU LINZ', 'name1' => 'Vies Neu GmbH', 'street' => 'Hafen 2', 'zip' => '4020', 'city' => 'Linz', 'uid' => 'ATU40000003', 'invoices' => 1]),
        $row(['tl_no' => '400005', 'address_id' => 'U-1', 'name1' => 'Uid Test GmbH', 'street' => 'Weg 5', 'zip' => '1010', 'city' => 'Wien', 'uid' => '']),
    ];
    $contacts = [
        ['address_id' => 'CF-1', 'first_name' => 'Stefan', 'last_name' => 'Michael', 'email' => 'stefan@cf.test', 'phone' => '', 'mobile' => '', 'responsible_for' => ''],
        ['address_id' => 'D-3', 'first_name' => 'Paula', 'last_name' => 'Potsdam', 'email' => 'paula@deutsch.test', 'phone' => '', 'mobile' => '', 'responsible_for' => ''],
        ['address_id' => 'V-1', 'first_name' => 'Vera', 'last_name' => 'Neu', 'email' => 'vera@viesneu.test', 'phone' => '', 'mobile' => '', 'responsible_for' => ''],
    ];
    $fetch = static fn(): array => ['addresses' => $addresses, 'contacts' => $contacts];
    $events = [];
    $audit = static function (string $event, int $user, string $type, string $id, array $data) use (&$events): void { $events[] = $event; };
    // Schreibweg ausdrücklich eingeschaltet: im Betrieb abgeschaltet (Adresspool, Entscheidung 18 vom 21.11.2026).
    $service = new TranslogicaImportService($pdo, true);
    $wc = new App\Services\TranslogicaSyncWeConnectData($pdo);
    $rows = array_column(App\Services\TranslogicaSyncComparison::compare(App\Services\TranslogicaSyncComparison::plan($addresses, $contacts, $wc->companyTenants()), $wc->load()), null, 'tl_no');
    $cat = array_map(static fn(array $r): string => $r['category'], $rows);
    tiCheck($cat['209367'] === 'vies' && (int)$rows['209367']['payload']['plan']['promote_branch_id'] === 949 && $cat['400001'] === 'change' && $cat['400002'] === 'change'
        && $cat['400003'] === 'vies' && $cat['400004'] === 'vies' && $cat['400005'] === 'review', 'Einstufung: '.json_encode($cat).' '.json_encode($rows['400005']['payload']['reasons']));
    tiCheck(str_contains(implode(' ', $rows['400005']['payload']['reasons']), 'UID in WeConnect (ATU50000000) weicht ab (Translogica ohne UID)'), 'UID-Abweichung in der Prüfliste');

    // 1. Trockenlauf „VIES abweichend“: nichts gespeichert.
    $before = (int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn();
    $dry = $service->enqueue('dry', 'vies', 1, null, 42);
    $service->processNext($fetch, $audit);
    $dryItems = array_column($service->run((int)$dry['id'])['summary']['items'], null, 'tl_no');
    tiCheck(($dryItems['209367']['status'] ?? '') === 'planned' && ($dryItems['400003']['status'] ?? '') === 'planned' && ($dryItems['400004']['status'] ?? '') === 'planned'
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn() === $before && (int)$pdo->query('SELECT COUNT(*) FROM customer_addresses WHERE id=949')->fetchColumn() === 1,
        'Trockenlauf VIES: geplant, nichts gespeichert: '.json_encode(array_map(static fn($i) => $i['status'].' '.$i['message'], $dryItems)));

    // 2. Import „VIES abweichend“.
    $vies = $service->enqueue('import', 'vies', 1, null, 42);
    $service->processNext($fetch, $audit);
    $items = array_column($service->run((int)$vies['id'])['summary']['items'], null, 'tl_no');
    $c20 = $pdo->query('SELECT street, zip, city, default_loading_time_from f, default_loading_note n, internal_note FROM customers WHERE id=20')->fetch();
    tiCheck($c20['street'] === 'Kärntner Straße 6' && $c20['city'] === 'St.Michael/Stmk.' && $c20['f'] === null && $c20['n'] === null && str_contains((string)$c20['internal_note'], 'ADDRESS0'),
        'A: Hauptadresse aus VIES, Ladedaten der übernommenen Niederlassung, Notiz übernommen: '.json_encode($c20).' '.json_encode($items['209367'] ?? null));
    $bruck = $pdo->query("SELECT id, default_loading_time_from f, default_loading_note n FROM customer_addresses WHERE customer_id=20 AND city='Bruck an der Mur'")->fetch();
    tiCheck($bruck && $bruck['f'] === '07:00:00' && $bruck['n'] === 'Rampe 3', 'A: bisherige Hauptadresse ist Niederlassung mit ihren Ladedaten');
    tiCheck((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses WHERE id=949')->fetchColumn() === 0
        && $pdo->query('SELECT customer_address_id FROM customer_contacts WHERE id=201')->fetchColumn() === null
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids WHERE customer_id=20 AND customer_address_id IS NULL AND is_active=1')->fetchColumn() === 2
        && $pdo->query('SELECT customer_address_id FROM leads')->fetchColumn() === null, 'A: Niederlassung 949 aufgelöst, Kontakt, TL-/SN-Nummer und Lead an der Hauptadresse');
    $vn = $pdo->query("SELECT id, street, city, is_billing FROM customers WHERE uid_number='ATU40000003'")->fetchAll();
    tiCheck(count($vn) === 1 && $vn[0]['street'] === 'Hauptplatz 1' && (int)$vn[0]['is_billing'] === 0, 'D: ein Unternehmen mit VIES-Hauptadresse: '.json_encode($vn).json_encode([$items['400003'] ?? null, $items['400004'] ?? null]));
    $vnId = (int)$vn[0]['id'];
    $vnBranches = $pdo->query('SELECT a.city, a.is_billing, x.source_customer_number n FROM customer_addresses a LEFT JOIN customer_external_ids x ON x.customer_address_id=a.id AND x.source_customer_number IS NOT NULL WHERE a.customer_id='.$vnId.' ORDER BY a.city')->fetchAll();
    tiCheck($vnBranches === [['city' => 'Graz', 'is_billing' => 1, 'n' => '400003'], ['city' => 'Linz', 'is_billing' => 1, 'n' => '400004']], 'D: TL-Adressen als Niederlassung + Rechnungsadresse mit TL-Nummer: '.json_encode($vnBranches));
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_contacts WHERE customer_id=".$vnId." AND email='vera@viesneu.test' AND customer_address_id IS NOT NULL")->fetchColumn() === 1, 'D: Kontakt an der TL-Niederlassung');

    // 3. Import „Ändern“.
    $change = $service->enqueue('import', 'change', 1, null, 42);
    $service->processNext($fetch, $audit);
    $citems = array_column($service->run((int)$change['id'])['summary']['items'], null, 'tl_no');
    $c30 = $pdo->query('SELECT name, street FROM customers WHERE id=30')->fetch();
    tiCheck($c30['name'] === 'Deutsch GmbH & Co KG' && $c30['street'] === 'Neue Straße 5', 'B: Name und Adresse aus TL: '.json_encode($c30).json_encode($citems['400001'] ?? null));
    tiCheck($pdo->query('SELECT name FROM customer_addresses WHERE id=31')->fetchColumn() === 'Werk Spandau Neu'
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_addresses WHERE customer_id=30 AND city='Potsdam'")->fetchColumn() === 1
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_contacts c JOIN customer_addresses a ON a.id=c.customer_address_id WHERE c.email='paula@deutsch.test' AND a.city='Potsdam'")->fetchColumn() === 1, 'B: Niederlassung überschrieben, Potsdam neu mit Kontakt');
    $c40 = $pdo->query('SELECT city FROM customers WHERE id=40')->fetchColumn();
    $kiel = $pdo->query("SELECT a.id, a.is_billing, x.source_customer_number n FROM customer_addresses a JOIN customer_external_ids x ON x.customer_address_id=a.id WHERE a.customer_id=40 AND a.city='Kiel'")->fetch();
    tiCheck($c40 === 'Hamburg' && $kiel && (int)$kiel['is_billing'] === 1 && $kiel['n'] === '400002'
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE customer_id=40 AND source_customer_number='400002'")->fetchColumn() === 1, 'C: Sitz bleibt, TL-Adresse Niederlassung + Rechnungsadresse, TL-Nummer umgehängt: '.json_encode($kiel).json_encode($citems['400002'] ?? null));
    tiCheck($pdo->query('SELECT uid_number FROM customers WHERE id=50')->fetchColumn() === 'ATU50000000', 'E: UID unverändert');

    // 4. Rücknahme „VIES abweichend“: Niederlassung 949 wieder da, Verweise zurück, neues Unternehmen gelöscht.
    $undo = $service->enqueue('undo', '', 0, null, 42, '', (int)$vies['id']);
    $service->processNext($fetch, $audit);
    $undoRun = $service->run((int)$undo['id']);
    $c20 = $pdo->query('SELECT street, city, default_loading_time_from f, internal_note FROM customers WHERE id=20')->fetch();
    tiCheck($c20['street'] === 'Industriestraße 1' && $c20['f'] === '07:00:00' && $c20['internal_note'] === null, 'Rücknahme A: Hauptadresse und Ladedaten zurück: '.json_encode($c20).json_encode($undoRun['summary']));
    tiCheck($pdo->query('SELECT name FROM customer_addresses WHERE id=949')->fetchColumn() === 'CF Austria St. Michael'
        && (int)$pdo->query('SELECT customer_address_id FROM customer_contacts WHERE id=201')->fetchColumn() === 949
        && (int)$pdo->query('SELECT COUNT(*) FROM customer_external_ids WHERE customer_address_id=949')->fetchColumn() === 2
        && (int)$pdo->query('SELECT customer_address_id FROM leads')->fetchColumn() === 949
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_addresses WHERE customer_id=20 AND city='Bruck an der Mur'")->fetchColumn() === 0, 'Rücknahme A: Niederlassung 949 und Verweise wiederhergestellt');
    tiCheck((int)$pdo->query("SELECT COUNT(*) FROM customers WHERE uid_number='ATU40000003'")->fetchColumn() === 0 && $undoRun['summary']['kept'] === 0, 'Rücknahme D: neues Unternehmen entfernt');

    // 5. Rücknahme „Ändern“.
    $undo = $service->enqueue('undo', '', 0, null, 42, '', (int)$change['id']);
    $service->processNext($fetch, $audit);
    tiCheck($pdo->query('SELECT name FROM customers WHERE id=30')->fetchColumn() === 'Deutsch GmbH' && $pdo->query('SELECT name FROM customer_addresses WHERE id=31')->fetchColumn() === 'Werk Spandau'
        && (int)$pdo->query("SELECT COUNT(*) FROM customer_addresses WHERE customer_id IN (30,40)")->fetchColumn() === 1
        && $pdo->query("SELECT customer_address_id FROM customer_external_ids WHERE source_customer_number='400002'")->fetchColumn() === null, 'Rücknahme B/C: Vorwerte zurück: '.json_encode($service->run((int)$undo['id'])['summary']));

    echo "translogica_import_change_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
