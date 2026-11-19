<?php
declare(strict_types=1);
// Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522) gegen die isolierte lokale MariaDB:
// Migration zweimal auf einer Kopie der Produktionsstruktur von customer_contacts (Stand 19.11.2026, nur Schema),
// Bestandsdaten unverändert, Auswahllisten und automatische Absender-Zuordnung ohne Funktionspostfächer.
require dirname(__DIR__).'/vendor/autoload.php';

use App\Services\CooperationAgreementService;
use App\Services\CustomerContactFunctionMailbox as M;
use App\Services\LeadMailContactService;
use App\Services\LeadMailCustomerService;
use App\Services\MailOfferSourceService;

$checks = 0;
function checkMailbox(bool $ok, string $message): void { global $checks; if (!$ok) throw new RuntimeException($message); $checks++; }

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
checkMailbox(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Wrong local runtime');
checkMailbox(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Missing synthetic instance marker');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
checkMailbox(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Not isolated synthetic database');

$db = 'weconnect_function_mailbox_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try {
    $pdo->exec('USE `'.$db.'`');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,name VARCHAR(190) NOT NULL,email VARCHAR(255) NULL,status VARCHAR(30) NOT NULL DEFAULT 'active') ENGINE=InnoDB");
    $pdo->exec('CREATE TABLE customer_addresses(id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED NOT NULL) ENGINE=InnoDB');
    $structure = (string)file_get_contents(__DIR__.'/fixtures/prod_customer_contacts_20261119.sql');
    checkMailbox(str_contains($structure, 'CREATE TABLE `customer_contacts`') && str_contains($structure, '`is_payment_advice_contact`'), 'Produktionsstruktur (inkl. Migration 521) fehlt');
    $pdo->exec($structure);
    $pdo->exec("INSERT INTO customers(id,name,email) VALUES(1,'Alpha GmbH','office@alpha.test'),(2,'Beta AG','office@beta.test')");
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,salutation,first_name,last_name,email,status,is_primary,created_at,updated_at) VALUES
        (11,1,'frau','Anna','Ast','anna@alpha.test','active',1,NOW(),NOW()),(12,1,'herr','Bernd','Berg','rechnung@alpha.test','active',0,NOW(),NOW()),(21,2,'frau','Clara','Chef','clara@beta.test','active',1,NOW(),NOW())");
    $before = $pdo->query('SELECT * FROM customer_contacts ORDER BY id')->fetchAll();

    // Vor Migration: alles wie bisher
    checkMailbox(!M::available($pdo) && M::selectionFilterSql($pdo) === '', 'Vor Migration kein Filter');
    checkMailbox(count(LeadMailContactService::options($pdo, 1)) === 2, 'Vor Migration alle Kontakte in der Lead-Zuordnung');

    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/522_customer_contact_function_mailbox.sql');
    foreach ([1, 2] as $run) {
        foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
        App\Core\DatabaseSchema::forget($pdo);
    }
    $columns = $pdo->query("SELECT COLUMN_NAME,IS_NULLABLE,COLUMN_DEFAULT,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_contacts' AND COLUMN_NAME IN ('is_function_mailbox','function_label') ORDER BY ORDINAL_POSITION")->fetchAll();
    checkMailbox(count($columns) === 2 && $columns[0]['IS_NULLABLE'] === 'NO' && (string)$columns[0]['COLUMN_DEFAULT'] === '0' && $columns[1]['DATA_TYPE'] === 'varchar' && (int)$columns[1]['CHARACTER_MAXIMUM_LENGTH'] === 190, 'Spalten nach zweifacher Migration');
    $after = $pdo->query('SELECT * FROM customer_contacts ORDER BY id')->fetchAll();
    checkMailbox(array_map(static fn(array $r): array => array_diff_key($r, ['is_function_mailbox' => 1, 'function_label' => 1]), $after) === $before, 'Bestandsdaten unverändert');
    checkMailbox(array_unique(array_column($after, 'is_function_mailbox')) === ['0'] || array_unique(array_column($after, 'is_function_mailbox')) === [0], 'Bestand bleibt Person');
    checkMailbox(M::available($pdo), 'Spalten erkannt');

    // Funktionspostfach anlegen wie die Maske (storable)
    $values = M::storable($pdo, M::fromPost(['is_function_mailbox' => '1', 'function_label' => 'Rechnungen, Mahnung']));
    $pdo->prepare('UPDATE customer_contacts SET is_function_mailbox=:f, function_label=:l, salutation="", first_name=NULL, last_name=NULL WHERE id=12')->execute([':f' => $values['is_function_mailbox'], ':l' => $values['function_label']]);
    $pdo->exec("INSERT INTO customer_contacts(id,customer_id,email,status,is_function_mailbox,function_label,is_dunning_contact,created_at,updated_at) VALUES(22,2,'mahnung@beta.test','active',1,'Mahnung',1,NOW(),NOW())");

    // Lead: Zuordnung einer Mail zum Lead (Auswahl) ohne Funktionspostfach
    checkMailbox(array_column(LeadMailContactService::options($pdo, 1), 'id') === [11], 'Lead-Zuordnung ohne Funktionspostfach');
    $failed = false;
    try { LeadMailContactService::validate($pdo, 1, 12); } catch (RuntimeException) { $failed = true; }
    checkMailbox($failed, 'Funktionspostfach als Lead-Ansprechpartner abgelehnt');

    // Kooperationsvereinbarung
    checkMailbox(array_column(CooperationAgreementService::customerContacts($pdo, 1), 'id') === [11] && array_column(CooperationAgreementService::customerContacts($pdo, 2), 'id') === [21], 'Kooperation ohne Funktionspostfach');

    // Automatische Absender-Zuordnung: Funktionspostfach wird nicht Ansprechpartner
    $sender = LeadMailCustomerService::matchSender($pdo, 'rechnung@alpha.test');
    checkMailbox($sender['contact_id'] === 0, 'Lead aus Mail: Funktionspostfach nicht als Ansprechpartner');
    checkMailbox(LeadMailCustomerService::matchSender($pdo, 'anna@alpha.test')['contact_id'] === 11, 'Lead aus Mail: Person weiterhin erkannt');
    $offer = MailOfferSourceService::match($pdo, 'mahnung@beta.test');
    checkMailbox($offer['contact_id'] === 0, 'Angebot aus Mail: Funktionspostfach nicht als Ansprechpartner');
    checkMailbox(MailOfferSourceService::match($pdo, 'clara@beta.test')['contact_id'] === 21, 'Angebot aus Mail: Person weiterhin erkannt');

    // Auswahlfilter in SQL (Angebots-/Lead-Suche, Preisanfrage, Termin-Teilnehmer nutzen denselben Ausdruck)
    $ids = $pdo->query('SELECT cc.id FROM customer_contacts cc WHERE cc.customer_id IN (1,2)'.M::selectionFilterSql($pdo).' ORDER BY cc.id')->fetchAll(PDO::FETCH_COLUMN);
    checkMailbox(array_map('intval', $ids) === [11, 21], 'Auswahlfilter');
    $plan = $pdo->query('EXPLAIN SELECT cc.id FROM customer_contacts cc WHERE cc.customer_id=1'.M::selectionFilterSql($pdo))->fetchAll();
    checkMailbox((string)($plan[0]['key'] ?? '') !== '', 'Abfrage nutzt weiterhin einen Index über customer_id: '.json_encode($plan));

    // Anzeige mit gespeichertem Datensatz
    $row = $pdo->query('SELECT * FROM customer_contacts WHERE id=12')->fetch();
    checkMailbox(App\Services\PersonNameService::listLabel($row) === 'Rechnungen, Mahnung' && App\Services\CustomerContactNameService::formalSalutation($row) === 'Sehr geehrte Damen und Herren', 'Anzeige und Anrede aus Datensatz');

    echo "Funktionspostfach (MariaDB): {$checks} Prüfungen bestanden.\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
