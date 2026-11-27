<?php
declare(strict_types=1);
// Zusatzfelder der Ansprechpartner und Translogica-Auffüllplan (Nutzerauftrag 19.11.2026, Migration 521).
// Reine Dienste ohne Produktivdaten; SQLite für Spalten-/Niederlassungsprüfungen.

require __DIR__.'/../vendor/autoload.php';

use App\Services\ContactLanguageCatalog as L;
use App\Services\ContactPhoneNumber as P;
use App\Services\CustomerContactAdditionalFields as F;
use App\Services\TranslogicaContactFill as T;

$checks = 0;
function check(bool $ok, string $label): void { global $checks; if (!$ok) { fwrite(STDERR, "FEHLER: $label\n"); exit(1); } $checks++; }

// 1. Sprachen
check(count(L::all()) >= 180 && L::name('pl') === 'Polnisch' && L::name('de') === 'Deutsch', 'Sprachliste vollständig, deutsch benannt');
check(L::normalize(' EN ') === 'en' && L::normalize('xx') === '' && L::normalize('') === '', 'Sprachcode normalisiert, unbekannt leer');
check(L::fromCulture('cs-CZ') === 'cs' && L::fromCulture('de-AT') === 'de' && L::fromCulture('') === '', 'TL-CultureName auf ISO-639-1');
$names = array_values(L::all());
$sorted = $names; $collator = new Collator('de_DE'); usort($sorted, [$collator, 'compare']);
check($names === $sorted, 'Sprachliste alphabetisch nach deutscher Bezeichnung');

// 2. Telefonnummern aus Translogica
check(P::fromTranslogica(' +43 664  123 4567 ') === ['value' => '+43 664 123 4567', 'international' => true], '+ bleibt, Leerzeichen bereinigt, Gliederung erhalten');
check(P::fromTranslogica('0049 89 1234567') === ['value' => '+49 89 1234567', 'international' => true], '00 wird +');
check(P::fromTranslogica('+43 (0) 1 234567') === ['value' => '+43 1 234567', 'international' => true], '(0) nach Landesvorwahl entfernt');
check(P::fromTranslogica('+43 7252 12345-12') === ['value' => '+43 7252 12345-12', 'international' => true], 'Durchwahl mit Bindestrich bleibt');
check(P::fromTranslogica('0664 1234567') === ['value' => '0664 1234567', 'international' => false], 'national unverändert, nicht international');
check(P::fromTranslogica('66412345678') === ['value' => '66412345678', 'international' => false], 'ohne Kennung unverändert, nicht international');
check(P::fromTranslogica('+43 1 234567, +43 1 765432')['international'] === false, 'mehrere Nummern nicht international');
check(P::fromTranslogica('+43 1 234567 Zentrale')['value'] === '+43 1 234567 Zentrale' && !P::fromTranslogica('+43 1 234567 Zentrale')['international'], 'Text unverändert, nicht international');
check(P::fromTranslogica('') === ['value' => '', 'international' => false], 'leer bleibt leer');
check(P::key('+43 (0) 664 / 123-45') === P::key('0043 664 12345'), 'Vergleichsschlüssel ignoriert Schreibweise');
check(P::needsHint('0664 1') && !P::needsHint('+43 664 1234567') && !P::needsHint(''), 'Hinweis nur bei nicht internationaler Nummer');

// 3. Auffüllplan
$origin = ['wc_branch_id' => null, 'label' => 'Hauptadresse'];
$tl = T::fromSource(['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@example.test', 'phone' => '+43 1 234567', 'mobile' => '0664 1234567',
    'phone_private' => '', 'responsible_for' => 'Dispo', 'salutation' => 'Frau', 'title' => 'Mag.', 'language_culture' => 'de-AT',
    'is_primary' => 1, 'is_invoice_contact' => 1, 'is_dunning_contact' => 1, 'is_cmr_contact' => 0, 'is_payment_advice_contact' => 0]);
check(!isset($tl['phone_private']) && $tl['flags'] === ['is_primary', 'is_invoice_contact', 'is_dunning_contact'] && $tl['salutation'] === 'frau' && $tl['language_code'] === 'de', 'TL-Kontakt kompakt abgebildet');

$new = T::plan($tl, null, $origin);
check($new['fill']['salutation'] === 'frau' && $new['fill']['department'] === 'Dispo' && $new['fill']['phone'] === '+43 1 234567' && $new['fill']['mobile'] === '0664 1234567'
    && $new['fill']['is_dunning_contact'] === 1 && $new['differences'] === [] && $new['not_international'] === ['mobile'], 'Neuanlage: alle Werte, nationale Mobilnummer gekennzeichnet');

$wc = ['first_name' => 'Erika', 'last_name' => 'Muster', 'email' => 'erika@example.test', 'phone' => '+43 1 999999', 'mobile' => '', 'salutation' => 'frau', 'department' => 'Verkauf', 'is_primary' => 1];
$plan = T::plan($tl, $wc, $origin);
// Abweichungen kommen ins Info-Feld statt Telefon 2/E-Mail 2/Notiz (Nutzerentscheidung 20.11.2026).
check(!isset($plan['fill']['phone_2']) && ($plan['differences']['phone'] ?? null) === ['wc' => '+43 1 999999', 'tl' => '+43 1 234567', 'text' => '+43 1 234567'] && ($plan['fill']['mobile'] ?? '') === '0664 1234567', 'Abweichendes Telefon → Abweichung, leeres Mobil gefüllt: '.json_encode($plan));
check(!isset($plan['fill']['is_primary']) && $plan['fill']['is_invoice_contact'] === 1, 'Zuständigkeiten nur ergänzt');
check(($plan['differences']['department'] ?? null) === ['wc' => 'Verkauf', 'tl' => 'Dispo', 'text' => 'Dispo'] && !isset($plan['fill']['department']), 'Abweichende Abteilung als Abweichung, WeConnect-Wert bleibt');
check(($plan['fill']['title'] ?? '') === 'Mag.' && ($plan['fill']['language_code'] ?? '') === 'de', 'Leerer Titel/Sprache gefüllt');

$wcFull = array_replace($wc, ['phone_2' => '+43 1 555555', 'mobile' => '+43 664 7777777', 'department' => 'Dispo', 'language_code' => 'en']);
$plan = T::plan($tl, $wcFull, $origin);
check(($plan['differences']['phone']['tl'] ?? '') === '+43 1 234567' && ($plan['differences']['mobile']['tl'] ?? '') === '0664 1234567' && ($plan['differences']['mobile']['text'] ?? '') === '0664 1234567 (nicht international)'
    && ($plan['differences']['language_code'] ?? null) === ['wc' => 'en', 'tl' => 'de', 'text' => 'Deutsch'] && !isset($plan['fill']['phone_2']), 'Telefon, Mobil, Sprache → Abweichungen: '.json_encode($plan['differences']));

$same = T::plan($tl, ['first_name' => 'erika', 'last_name' => 'MUSTER', 'email' => 'Erika@Example.test', 'phone' => '+43 (0)1 234 567', 'mobile' => '0664/1234567',
    'salutation' => 'frau', 'title' => 'Mag.', 'department' => 'dispo', 'language_code' => 'de', 'is_primary' => 1, 'is_invoice_contact' => 1, 'is_dunning_contact' => 1], $origin);
check($same['fill'] === [] && $same['differences'] === [], 'Gleiche Werte in anderer Schreibweise: nichts zu tun');

$mailPlan = T::plan(['email' => 'neu@example.test'], ['email' => 'alt@example.test'], $origin);
check($mailPlan['fill'] === [] && $mailPlan['differences'] === ['email' => ['wc' => 'alt@example.test', 'tl' => 'neu@example.test', 'text' => 'neu@example.test']], 'Abweichende E-Mail → Abweichung');
$mailPlan = T::plan(['email' => 'zwei@example.test'], ['email' => 'alt@example.test', 'email_2' => 'zwei@example.test'], $origin);
check($mailPlan['fill'] === [] && $mailPlan['differences'] === [], 'TL-E-Mail als E-Mail 2 bekannt → nichts');

$twoPhones = T::plan(['phone' => '+43 1 111111', 'phone_private' => '+43 1 222222'], ['phone' => '+43 1 999999'], $origin);
check($twoPhones['fill'] === ['phone_private' => '+43 1 222222'] && array_keys($twoPhones['differences']) === ['phone'], 'Privattelefon füllt eigenes leeres Feld, Telefon → Abweichung');
$twoPhones = T::plan(['phone' => '+43 1 111111', 'mobile' => '+43 664 222222'], ['phone' => '+43 1 999999', 'mobile' => '+43 664 999999'], $origin);
check($twoPhones['fill'] === [] && array_keys($twoPhones['differences']) === ['phone', 'mobile'], 'Telefon und Mobil abweichend → zwei Abweichungen');

$branch = ['wc_branch_id' => 42, 'label' => 'Lager Wels'];
check(T::plan(['last_name' => 'X'], ['last_name' => 'X'], $branch)['fill'] === ['customer_address_id' => 42], 'Niederlassung gefüllt');
check(T::plan(['last_name' => 'X'], ['last_name' => 'X', 'customer_address_id' => 42], $branch)['fill'] === [], 'Gleiche Niederlassung: nichts');
check(T::plan(['last_name' => 'X'], ['last_name' => 'X', 'customer_address_id' => 7], $branch)['differences'] === ['customer_address_id' => ['wc' => '7', 'tl' => '42', 'text' => 'Lager Wels']], 'Andere Niederlassung → Abweichung');
check(T::display('language_code', 'pl') === 'Polnisch' && T::display('is_cmr_contact', 1) === 'ja' && T::display('customer_address_id', 42, [42 => 'Lager Wels']) === 'Lager Wels', 'Anzeige geplanter Werte');

// 4. Formularwerte, Prüfung, Spalten vor/nach Migration, Niederlassungsauswahl (SQLite)
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY, customer_id INTEGER, address_type TEXT, label TEXT, name TEXT, street TEXT, zip TEXT, city TEXT, country_code TEXT)");
$pdo->exec("INSERT INTO customer_addresses VALUES (1,10,'branch','','Lager','Hauptstraße 1','4600','Wels','AT'),(2,10,'billing','','Rechnung','','','Wien','AT'),(3,11,'branch','','Fremd','','','Graz','AT')");
$pdo->exec("CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY, customer_id INTEGER, customer_address_id INTEGER, email TEXT)");

$values = F::fromPost(['customer_address_id' => '1', 'email_2' => ' zwei@example.test ', 'phone_2' => '+43 1', 'phone_private' => '', 'language_code' => 'PL', 'is_cmr_contact' => 'on']);
check($values === ['customer_address_id' => 1, 'email_2' => 'zwei@example.test', 'phone_2' => '+43 1', 'phone_private' => '', 'language_code' => 'pl',
    'is_dunning_contact' => 0, 'is_cmr_contact' => 1, 'is_payment_advice_contact' => 0], 'Formularwerte gelesen');
check(F::errors($pdo, 10, $values) === [], 'Gültige Werte ohne Fehler');
check(F::errors($pdo, 10, ['customer_address_id' => 3, 'email_2' => 'x']) === ['Bitte für E-Mail 2 eine gültige E-Mail-Adresse eintragen.', 'Die gewählte Niederlassung gehört nicht zu diesem Unternehmen.'], 'Ungültige E-Mail 2 und fremde Niederlassung abgelehnt');
check(F::storable($pdo, $values) === ['customer_address_id' => 1], 'Vor Migration nur vorhandene Spalten speichern');
foreach (['email_2 TEXT', 'phone_2 TEXT', 'phone_private TEXT', 'language_code TEXT', 'is_dunning_contact INTEGER', 'is_cmr_contact INTEGER', 'is_payment_advice_contact INTEGER'] as $column) {
    $pdo->exec('ALTER TABLE customer_contacts ADD COLUMN '.$column);
}
$storable = F::storable($pdo, $values);
check($storable['phone_private'] === null && $storable['language_code'] === 'pl' && $storable['is_cmr_contact'] === 1 && count($storable) === 8, 'Nach Migration alle Spalten, leere Texte als NULL');
$options = F::branchOptions($pdo, 10);
check(count($options) === 1 && $options[0]['id'] === 1 && $options[0]['label'] === 'Lager, Hauptstraße 1, 4600 Wels, Österreich', 'Auswahl zeigt nur Niederlassungen des Unternehmens');
check(array_column(F::branchOptions($pdo, 10, 2), 'id') === [1, 2], 'Gespeicherte andere Adresse bleibt auswählbar');
check(F::branchOptions($pdo, 0) === [], 'Ohne Unternehmen keine Niederlassungen');

echo "Ansprechpartner-Zusatzfelder und Translogica-Auffüllplan: {$checks} Prüfungen bestanden.\n";
