<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Translogica-Import (Nutzerentscheidungen 20.11.2026, alle Mandanten) gegen eine isolierte MariaDB mit produktiver Tabellenstruktur:
// 1. Unternehmen werden immer von TL korrigiert, auch wenn sie seit dem Vergleich in WeConnect geändert wurden (Zahlungsziel ebenso).
// 2. Abweichungen eines Ansprechpartners kommen ins Info-Feld (Migration 529) statt Telefon 2/Notiz; „Übernehmen / Ablehnen“,
//    abgelehnt bis sich der TL-Wert ändert, erledigt wenn die Abweichung nicht mehr besteht, Mandantensicht, Rücknahme.
// 3. TranslogicaFieldLock: seit 21.11.2026 abgeschaltet (Adresspool, Entscheidung 10).
use App\Services\TranslogicaContactDifferences;
use App\Services\TranslogicaImportService;
use App\Services\TranslogicaImportWriter;
use App\Services\TranslogicaSyncComparison;
use App\Services\TranslogicaSyncWeConnectData;

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
function tdCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function tdThrows(callable $fn, string $needle, string $message): void
{
    try { $fn(); } catch (Throwable $e) { tdCheck(str_contains($e->getMessage(), $needle), $message.': '.$e->getMessage()); return; }
    throw new RuntimeException($message.': keine Ausnahme');
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tdCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
tdCheck(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO($dsn, posix_getpwuid($uid)['name'], '', $options);
$server = $admin->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
tdCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1, 'Wrong database instance');
$database = 'weconnect_tl_contact_diff_test_'.bin2hex(random_bytes(6));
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
    $pdo->exec("INSERT INTO app_tenants(id,code,name,access_enabled) VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind',1)");
    App\Services\VatCheckSchemaService::ensure($pdo);
    foreach (['518_translogica_sync_preview.sql', '520_translogica_vies_queue.sql', '527_translogica_import_foundation.sql', '529_translogica_contact_differences.sql'] as $file) {
        $migration = (string)file_get_contents(__DIR__.'/../_database/migrations/'.$file);
        foreach ([1, 2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    }
    App\Core\DatabaseSchema::forget($pdo);
    tdCheck(App\Core\DatabaseSchema::tableExists($pdo, 'customer_contact_tl_differences'), 'Migration 529 wiederholbar angelegt');

    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO tenant_customer_payment_rollout(id,enabled) VALUES(1,1)");
    $pdo->exec("INSERT INTO users VALUES(42,'Sys','sys@example.test','active'),(44,'Normal','n@example.test','active')");
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'sales','Vertrieb')");
    $pdo->exec("INSERT INTO user_roles VALUES(42,1),(44,2)");
    $pdo->exec("INSERT INTO customers(id,main_customer_number,name,legal_name,street,zip,city,country_code,uid_number,customer_type_code,created_at,updated_at) VALUES(7,'K00007','ACS Chem GmbH','ACS Chem GmbH','Erwin Schrödinger Str 9','2100','Korneuburg','AT','ATU77986468','company',NOW(),NOW()),
        (8,'K00008','Ohne TL GmbH','Ohne TL GmbH','Weg 1','1010','Wien','AT',NULL,'company',NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_external_ids(source,tenant_id,external_address_id,customer_id,source_customer_number,is_active,created_at,updated_at) VALUES('translogica',1,'A-210414',7,'210414',1,NOW(),NOW())");
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,revision) VALUES(1,7,30,1)");
    $pdo->exec("INSERT INTO customer_contacts(customer_id,first_name,last_name,email,phone,department,status,created_at,updated_at) VALUES(7,'Eva','Muster','eva@acs.test','+43 1 234','Verkauf','active',NOW(),NOW())");
    $evaId = (int)$pdo->query("SELECT id FROM customer_contacts WHERE email='eva@acs.test'")->fetchColumn();
    $pdo->exec("INSERT INTO customer_vat_checks(uid_checked,check_source,check_ok,is_valid,vies_name,vies_address,checked_at) VALUES
        ('ATU77986468','translogica',1,1,'ACS CHEM GMBH','Erwin Schrödinger-Straße 9\nAT-2100 Korneuburg',NOW())");

    $tlPhone = '+43 1 999';
    $addresses = [['cfg_company_id' => WZ, 'tl_no' => '210414', 'address_id' => 'A-210414', 'match_code' => 'ACS CHEM KORNEUBURG', 'name1' => 'ACS Chem GmbH', 'name2' => '',
        'street' => 'Erwin Schrödinger Str 9', 'zip' => '2100', 'city' => 'Korneuburg', 'country' => 'AT', 'eu' => 1, 'uid' => 'ATU77986468', 'allocation_type' => 0, 'fibu_locked' => 0,
        'invoices' => 50, 'last_invoice' => '2026-11-19', 'pay_title' => '15 Tage netto', 'pay_net_days' => 15, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
        'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0]];
    $contacts = static function () use (&$tlPhone): array {
        return [['address_id' => 'A-210414', 'first_name' => 'Eva', 'last_name' => 'Muster', 'email' => 'eva@acs.test', 'phone' => $tlPhone, 'mobile' => '', 'responsible_for' => 'Einkauf']];
    };
    $fetch = static function () use ($addresses, $contacts): array { return ['addresses' => $addresses, 'contacts' => $contacts()]; };
    $compare = static function () use ($pdo, $addresses, $contacts): array {
        $wc = new TranslogicaSyncWeConnectData($pdo);
        foreach (TranslogicaSyncComparison::compare(TranslogicaSyncComparison::plan($addresses, $contacts(), $wc->companyTenants()), $wc->load()) as $row) {
            if ($row['tl_no'] === '210414' && (int)$row['tenant_id'] === 1) return $row;
        }
        throw new RuntimeException('Vergleichszeile fehlt');
    };
    $newRun = static function () use ($pdo): int {
        $pdo->exec("INSERT INTO translogica_import_runs(mode,stage,tenant_id,status,requested_by,created_at) VALUES('import','rule',1,'completed',42,NOW())");
        return (int)$pdo->lastInsertIdForTable('translogica_import_runs');
    };
    $terms = new App\Tenancy\TenantCustomerPaymentTerms($pdo);
    $writer = new TranslogicaImportWriter($pdo);
    $diffs = static fn(): array => $pdo->query('SELECT field, wc_value, tl_value, status, tenant_id, tl_customer_no FROM customer_contact_tl_differences WHERE contact_id='.$evaId.' ORDER BY field')->fetchAll();

    // 1. TL korrigiert immer: Änderungen nach dem Vergleich (Straße, Zahlungsziel) werden trotzdem auf TL gesetzt.
    $row = $compare();
    $kind = TranslogicaImportService::classify($row, [], null)['kind'] ?? '';
    tdCheck($kind === 'rule', 'Einstufung „Unstrittig“: '.json_encode([$row['category'], $kind]));
    $pdo->exec("UPDATE customers SET street='Manuell geändert 1' WHERE id=7");
    $pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days=20, revision=revision+1 WHERE tenant_id=1 AND customer_id=7');
    $run1 = $newRun();
    $result = $writer->import([$row], $kind, $run1, 42, false)[0];
    tdCheck($result['status'] === 'written', 'Lauf 1 geschrieben: '.json_encode($result));
    tdCheck((string)$pdo->query('SELECT street FROM customers WHERE id=7')->fetchColumn() === 'Erwin Schrödinger-Straße 9', 'Straße trotz Änderung nach dem Vergleich aus TL/VIES korrigiert');
    tdCheck($terms->read(1, 7)['payment_terms_days'] === 15, 'Zahlungsziel trotz Änderung nach dem Vergleich aus TL');
    tdCheck(!str_contains(implode(' ', $result['notes']), 'bleibt'), 'Kein Hinweis „bleibt“ mehr: '.json_encode($result['notes']));

    // 2. Abweichungen ins Info-Feld: Telefon und Abteilung offen, WeConnect-Werte unverändert, Aktion im Ergebnis.
    $eva = $pdo->query('SELECT phone, phone_2, department, note FROM customer_contacts WHERE id='.$evaId)->fetch();
    tdCheck($eva['phone'] === '+43 1 234' && $eva['phone_2'] === null && $eva['department'] === 'Verkauf' && (string)$eva['note'] === '', 'Ansprechpartner unverändert: '.json_encode($eva));
    tdCheck($diffs() === [
        ['field' => 'department', 'wc_value' => 'Verkauf', 'tl_value' => 'Einkauf', 'status' => 'open', 'tenant_id' => 1, 'tl_customer_no' => '210414'],
        ['field' => 'phone', 'wc_value' => '+43 1 234', 'tl_value' => '+43 1 999', 'status' => 'open', 'tenant_id' => 1, 'tl_customer_no' => '210414'],
    ], 'Zwei offene Abweichungen: '.json_encode($diffs()));
    tdCheck(in_array('contact_difference', array_column($result['actions'], 'type'), true), 'Aktion „Abweichung zur Prüfung“ im Ergebnis');

    // 3. Wiederholung: keine doppelten oder geänderten Einträge.
    $run2 = $newRun();
    $writer->import([$compare()], 'rule', $run2, 42, false);
    tdCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_contact_tl_differences")->fetchColumn() === 2
        && (int)$pdo->query("SELECT COUNT(*) FROM translogica_import_log WHERE run_id=".$run2." AND table_name='customer_contact_tl_differences'")->fetchColumn() === 0, 'Wiederholung ohne Änderung');

    // 4. Sicht und Rechte: Sysadmin alle Mandanten, sonst der Grundmandant (Bestandsweg); fremder Mandant findet nichts.
    $service = new TranslogicaContactDifferences($pdo);
    tdCheck($service->visibleTenants(42) === null && $service->visibleTenants(44) === [1], 'Sichtbare Mandanten: '.json_encode([$service->visibleTenants(42), $service->visibleTenants(44)]));
    $contact = static fn(): array => $pdo->query('SELECT * FROM customer_contacts WHERE id='.$evaId)->fetch();
    tdCheck(count($service->open($contact(), [1])) === 2 && $service->open($contact(), [2]) === [] && $service->openCounts(7, [$contact()], null) === [$evaId => 2], 'Offene Abweichungen je Mandant und Badge-Zähler');
    $idOf = static fn(string $field): int => (int)$pdo->query("SELECT id FROM customer_contact_tl_differences WHERE contact_id=".$evaId." AND field='".$field."'")->fetchColumn();
    tdThrows(fn() => $service->decide($idOf('phone'), $evaId, 7, 'reject', 44, [2]), 'nicht gefunden', 'Fremder Mandant');
    tdThrows(fn() => $service->decide($idOf('phone'), $evaId, 8, 'reject', 44, [1]), 'nicht gefunden', 'Falsches Unternehmen');
    tdThrows(fn() => $service->decide($idOf('phone'), $evaId, 7, 'reject', 44, null), 'Keine Berechtigung', 'Alle-Mandanten-Sicht nur für Sysadmins');

    // 5. Ablehnen: WeConnect-Wert bleibt; doppelte Entscheidung abgewiesen. Übernehmen: TL-Wert gesetzt, Stammdatenprotokoll.
    $service->decide($idOf('phone'), $evaId, 7, 'reject', 44, [1]);
    tdCheck($contact()['phone'] === '+43 1 234', 'Abgelehnt: Telefon bleibt');
    tdThrows(fn() => $service->decide($idOf('phone'), $evaId, 7, 'accept', 44, [1]), 'bereits bearbeitet', 'Doppelte Entscheidung');
    $auditBefore = (int)$pdo->query("SELECT COUNT(*) FROM customer_master_audit WHERE entity='contact' AND entity_id=".$evaId)->fetchColumn();
    $accepted = $service->decide($idOf('department'), $evaId, 7, 'accept', 42, null);
    tdCheck($accepted === ['field' => 'department', 'changed' => true] && $contact()['department'] === 'Einkauf', 'Übernommen: Abteilung aus TL');
    tdCheck((int)$pdo->query("SELECT COUNT(*) FROM customer_master_audit WHERE entity='contact' AND entity_id=".$evaId)->fetchColumn() === $auditBefore + 1, 'Übernahme im Stammdatenprotokoll');
    tdCheck(array_column($service->open($contact(), null), 'field') === [] && $service->openCounts(7, [$contact()], null) === [], 'Keine offene Abweichung mehr sichtbar');

    // 6. Abgelehnt bleibt abgelehnt, solange TL gleich bleibt; neuer TL-Wert öffnet erneut; WeConnect = TL → erledigt.
    $run3 = $newRun();
    $writer->import([$compare()], 'rule', $run3, 42, false);
    tdCheck(array_column($diffs(), 'status', 'field') === ['department' => 'accepted', 'phone' => 'rejected'], 'Abgelehnt bleibt bei gleichem TL-Wert: '.json_encode($diffs()));
    $tlPhone = '+43 1 888';
    $run4 = $newRun();
    $writer->import([$compare()], 'rule', $run4, 42, false);
    $phone = array_column($diffs(), null, 'field')['phone'];
    tdCheck($phone['status'] === 'open' && $phone['tl_value'] === '+43 1 888', 'Neuer TL-Wert öffnet die Abweichung erneut: '.json_encode($phone));
    $pdo->exec("UPDATE customer_contacts SET phone='+43 (0)1 888' WHERE id=".$evaId);
    tdCheck($service->open($contact(), [1]) === [], 'Gleicher Wert in anderer Schreibweise wird nicht mehr angezeigt');
    $run5 = $newRun();
    $writer->import([$compare()], 'rule', $run5, 42, false);
    tdCheck(array_column($diffs(), 'status', 'field')['phone'] === 'resolved', 'Nicht mehr bestehende Abweichung erledigt');

    // 7. Rücknahme: erst Lauf 5, dann Lauf 4 → Abweichung wieder abgelehnt mit altem TL-Wert; Lauf 1 entfernt die Einträge.
    foreach ([$run5, $run4] as $undoRun) {
        $undo = $writer->undo($undoRun, $newRun(), 42);
        tdCheck($undo['kept'] === 0, 'Rücknahme Lauf '.$undoRun.': '.json_encode($undo));
    }
    $phone = array_column($diffs(), null, 'field')['phone'];
    tdCheck($phone['status'] === 'rejected' && $phone['tl_value'] === '+43 1 999', 'Rücknahme stellt Vorwerte der Abweichung her: '.json_encode($phone));
    $undo1 = $writer->undo($run1, $newRun(), 42);
    tdCheck($undo1['kept'] === 2 && count($diffs()) === 2, 'Nach dem Import entschiedene Abweichungen bleiben und werden gemeldet: '.json_encode($undo1));

    // 7b. GM-5 (28.11.2026): Stammdatenprotokoll und Rücknahme gehören zum Mandanten des Laufs, nicht zum Bestandsmandanten.
    $pdo->exec('UPDATE tenant_operation_primary SET tenant_id=2 WHERE id=1');
    $pdo->exec("UPDATE customers SET street='Manuell geändert 7b' WHERE id=7");
    $auditMax = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM customer_master_audit')->fetchColumn();
    $run7 = $newRun();
    $writer->import([$compare()], 'rule', $run7, 42, false);
    $tenants = $pdo->query('SELECT DISTINCT tenant_id FROM customer_master_audit WHERE id>'.$auditMax)->fetchAll(PDO::FETCH_COLUMN);
    tdCheck($tenants === [1], 'Import protokolliert unter dem Laufmandanten: '.json_encode($tenants));
    $auditMax = (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM customer_master_audit')->fetchColumn();
    $writer->undo($run7, $newRun(), 42);
    $tenants = $pdo->query('SELECT DISTINCT tenant_id FROM customer_master_audit WHERE id>'.$auditMax)->fetchAll(PDO::FETCH_COLUMN);
    tdCheck($tenants === [1], 'Rücknahme protokolliert unter dem Laufmandanten: '.json_encode($tenants));
    $pdo->exec('UPDATE tenant_operation_primary SET tenant_id=1 WHERE id=1');

    // 8. Feldsperre abgeschaltet (Adresspool, Entscheidung 10 vom 21.11.2026): auch mit aktiver TL-Nummer nicht verknüpft/gesperrt.
    $lock = App\Services\TranslogicaFieldLock::forCustomer($pdo, 7);
    tdCheck($lock === ['linked' => false, 'tenants' => []] && !App\Services\TranslogicaFieldLock::paymentLocked($lock, 1), 'Feldsperre abgeschaltet: '.json_encode($lock));

    echo "translogica_contact_differences_mariadb_test: OK\n";
} finally {
    $admin->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
