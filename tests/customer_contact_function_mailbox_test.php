<?php
declare(strict_types=1);
// Funktionspostfach bei Kunden-Ansprechpartnern (Nutzerauftrag 19.11.2026, Migration 522).
// Reine Dienste und SQLite ohne Produktivdaten; Datenbankabläufe gegen MariaDB: customer_contact_function_mailbox_mariadb_test.php.

require __DIR__.'/../vendor/autoload.php';

use App\Services\CustomerContactFunctionMailbox as M;
use App\Services\CustomerContactNameService as N;
use App\Services\PersonNameService as P;
use App\Services\TranslogicaContactFill as T;

$checks = 0;
function check(bool $ok, string $label): void { global $checks; if (!$ok) { fwrite(STDERR, "FEHLER: $label\n"); exit(1); } $checks++; }

// 1. Bezeichnung aus Zuständigkeiten (Reihenfolge Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis; sonst „Allgemein“)
check(M::labelFromResponsibilities(['is_dunning_contact' => 1]) === 'Mahnung', 'nur Mahnung');
check(M::labelFromResponsibilities(['is_dunning_contact' => 1, 'is_invoice_contact' => 1]) === 'Rechnungen, Mahnung', 'feste Reihenfolge unabhängig von der Eingabe');
check(M::labelFromResponsibilities(['is_payment_advice_contact' => 1, 'is_cmr_contact' => 1, 'is_dunning_contact' => 1, 'is_invoice_contact' => 1]) === 'Rechnungen, Mahnung, CMR-Anfrage, Zahlungsavis', 'alle vier');
check(M::labelFromResponsibilities([]) === 'Allgemein' && M::labelFromResponsibilities(['is_primary' => 1]) === 'Allgemein', 'ohne Zuständigkeit (auch nur Hauptkontakt) „Allgemein“');
check(M::isNameless(['first_name' => ' ', 'last_name' => '']) && !M::isNameless(['last_name' => 'Muster']) && !M::isNameless(['first_name' => 'Erika']), 'namenlos nur ohne Vor- und Nachname');

// 2. Formularwerte
check(M::fromPost(['is_function_mailbox' => '1', 'function_label' => '  Rechnungs   eingang ']) === ['is_function_mailbox' => 1, 'function_label' => 'Rechnungs eingang'], 'Checkbox und Bezeichnung gelesen, Leerraum bereinigt');
check(M::fromPost([]) === ['is_function_mailbox' => 0, 'function_label' => ''], 'ohne Checkbox Person');
check(mb_strlen(M::fromPost(['is_function_mailbox' => '1', 'function_label' => str_repeat('ä', 300)])['function_label']) === M::LABEL_MAX, 'Bezeichnung auf Spaltenlänge gekürzt');

// 3. Anzeige und Anrede
$mailbox = ['is_function_mailbox' => 1, 'function_label' => 'Rechnungen, Mahnung', 'email' => 'rechnung@example.test', 'salutation' => 'herr', 'last_name' => '', 'title' => 'Dr.'];
check(P::listLabel($mailbox) === 'Rechnungen, Mahnung' && P::admin($mailbox) === 'Rechnungen, Mahnung', 'Listen zeigen die Bezeichnung ohne Titelzusatz');
check(N::display($mailbox) === 'Rechnungen, Mahnung', 'Kontaktanzeige: Bezeichnung');
check(N::formalSalutation($mailbox) === 'Sehr geehrte Damen und Herren', 'Funktionspostfach: immer „Sehr geehrte Damen und Herren“, auch mit Anrede Herr');
check(P::listLabel(['is_function_mailbox' => 1, 'function_label' => '', 'email' => 'x@example.test']) === 'x@example.test', 'ohne Bezeichnung E-Mail');
$person = ['salutation' => 'frau', 'title' => 'Mag.', 'first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'e@example.test'];
check(P::listLabel($person) === 'Muster, Erika (Mag.)' && N::formalSalutation($person) === 'Sehr geehrte Frau Mag. Muster' && N::display($person) === 'Mag. Erika Muster', 'Personen unverändert');
check(P::listLabel($person + ['is_function_mailbox' => 0, 'function_label' => 'X']) === 'Muster, Erika (Mag.)', 'Kennzeichen 0: Bezeichnung ignoriert');

// 4. Translogica-Auffüllplan
$origin = ['wc_branch_id' => null, 'label' => 'Hauptadresse'];
$tl = T::fromSource(['first_name' => '', 'last_name' => '', 'email' => 'rechnung@example.test', 'salutation' => 'Firma', 'title' => 'Ing.',
    'is_primary' => 1, 'is_invoice_contact' => 1, 'is_dunning_contact' => 1, 'is_cmr_contact' => 0, 'is_payment_advice_contact' => 0]);
$new = T::plan($tl, null, $origin);
check(($new['fill']['is_function_mailbox'] ?? 0) === 1 && ($new['fill']['function_label'] ?? '') === 'Rechnungen, Mahnung', 'Neuanlage ohne Namen: Funktionspostfach mit Bezeichnung aus Zuständigkeiten');
check(!isset($new['fill']['salutation']) && !isset($new['fill']['title']) && ($new['fill']['is_primary'] ?? 0) === 1 && ($new['fill']['email'] ?? '') === 'rechnung@example.test', 'Anrede/Titel nicht übernommen, Hauptkontakt und E-Mail schon');
check(T::LABELS['is_function_mailbox'] === 'Funktionspostfach' && T::LABELS['function_label'] === 'Bezeichnung' && T::display('is_function_mailbox', 1) === 'ja', 'Testlauf-Beschriftung');
$general = T::plan(T::fromSource(['email' => 'info@example.test']), null, $origin);
check(($general['fill']['function_label'] ?? '') === 'Allgemein', 'ohne Zuständigkeit „Allgemein“');
$existingPerson = T::plan($tl, ['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'rechnung@example.test'], $origin);
check(!isset($existingPerson['fill']['is_function_mailbox']) && !isset($existingPerson['fill']['function_label']), 'bestehende Person wird nicht umgewandelt');
$existingMailbox = T::plan($tl, ['is_function_mailbox' => 1, 'email' => 'rechnung@example.test'], $origin);
check(($existingMailbox['fill']['function_label'] ?? '') === 'Rechnungen, Mahnung' && !isset($existingMailbox['fill']['is_function_mailbox']), 'bestehendem Funktionspostfach fehlende Bezeichnung ergänzt');
$labelled = T::plan($tl, ['is_function_mailbox' => 1, 'function_label' => 'Buchhaltung', 'email' => 'rechnung@example.test'], $origin);
check(!isset($labelled['fill']['function_label']), 'vorhandene Bezeichnung bleibt');
$personTl = T::plan(T::fromSource(['first_name' => 'Erika', 'last_name' => 'Muster', 'salutation' => 'Frau', 'email' => 'e@example.test']), null, $origin);
check(!isset($personTl['fill']['is_function_mailbox']) && ($personTl['fill']['salutation'] ?? '') === 'frau', 'TL-Person bleibt Person');

// 5. Zuordnung im Testlauf: ohne E-Mail und Namen keine Zuordnung über den leeren Namen
$pairs = App\Services\TranslogicaSyncComparison::contactPairs(
    [['role' => 'main', 'name1' => 'Muster', 'city' => 'Graz', 'contacts' => [['first_name' => '', 'last_name' => '', 'phone' => '+43 1 1']]]],
    [['first_name' => '', 'last_name' => '', 'email' => 'rechnung@example.test', 'is_function_mailbox' => 1]]
);
check(count(array_filter($pairs, static fn(array $p): bool => $p['status'] === 'both')) === 0, 'namenloser TL-Kontakt ohne E-Mail wird (bestehende Regel) keinem WeConnect-Postfach zugeordnet');

// 6. Spalten vor/nach Migration 522 (SQLite)
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY, customer_id INTEGER, email TEXT)');
$values = M::fromPost(['is_function_mailbox' => '1', 'function_label' => 'Mahnung']);
check(!M::available($pdo) && M::storable($pdo, $values) === [] && M::selectionFilterSql($pdo) === '', 'vor Migration: nichts speichern, nicht filtern');
$pdo->exec('ALTER TABLE customer_contacts ADD COLUMN is_function_mailbox INTEGER NOT NULL DEFAULT 0');
$pdo->exec('ALTER TABLE customer_contacts ADD COLUMN function_label TEXT');
App\Core\DatabaseSchema::forget($pdo);
check(M::available($pdo) && M::storable($pdo, $values) === ['is_function_mailbox' => 1, 'function_label' => 'Mahnung'], 'nach Migration gespeichert');
check(M::storable($pdo, ['is_function_mailbox' => 0, 'function_label' => 'Mahnung']) === ['is_function_mailbox' => 0, 'function_label' => null], 'Person: Bezeichnung geleert');
check(M::selectionFilterSql($pdo) === ' AND COALESCE(cc.is_function_mailbox,0)=0' && M::selectionFilterSql($pdo, '') === ' AND COALESCE(is_function_mailbox,0)=0', 'Auswahlfilter mit/ohne Alias');
$pdo->exec("INSERT INTO customer_contacts VALUES (1,5,'a@example.test',0,NULL),(2,5,'b@example.test',1,'Mahnung')");
check($pdo->query('SELECT id FROM customer_contacts cc WHERE customer_id=5'.M::selectionFilterSql($pdo))->fetchAll(PDO::FETCH_COLUMN) === [1], 'Filter blendet Funktionspostfach aus');

echo "Funktionspostfach: {$checks} Prüfungen bestanden.\n";
