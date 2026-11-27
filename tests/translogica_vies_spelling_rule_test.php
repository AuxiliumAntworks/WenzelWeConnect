<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Regel „Schreibweise VIES + Auffüllen“ und Matchcode (Nutzerentscheidungen 19.11.2026, Beispiel TL 210414):
// nur Schreibweise anders (Schreibvergleich, nicht VIES-Wert 100 %) → VIES-Schreibweise; nur Groß-/Kleinschreibung → WeConnect
// bleibt; italienische Provinz am VIES-Ort wird ignoriert; leere WeConnect-Felder auffüllen; Matchcode folgt Translogica.
use App\Services\TranslogicaSyncComparison as C;
use App\Services\TranslogicaViesMatch as M;

function trCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

const TR_WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
$tenants = [TR_WZ => 1];
$address = static fn(array $o): array => $o + [
    'cfg_company_id' => TR_WZ, 'tl_no' => '210414', 'address_id' => '48FE5D02-A007-46F9-AF2C-E38B83410E59',
    'match_code' => 'ACS CHEM KORNEUBURG', 'name1' => 'ACS Chem GmbH', 'name2' => '', 'street' => 'Erwin Schrödinger Str 9', 'zip' => '2100', 'city' => 'Korneuburg',
    'country' => 'AT', 'eu' => 1, 'uid' => 'ATU77986468', 'allocation_type' => 0, 'fibu_locked' => 0, 'invoices' => 50,
    'last_invoice' => '2026-11-19', 'pay_title' => '15 Tage netto', 'pay_net_days' => 15, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
    'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0,
];
$customer = ['name' => 'ACS Chem GmbH', 'name_addition' => '', 'street' => 'Erwin Schrödinger Str 9', 'zip' => '2100', 'city' => 'Korneuburg', 'country_code' => 'AT', 'uid' => 'ATU77986468', 'private' => false, 'match_code' => ''];
$state = static fn(array $customer, array $o = []): array => array_replace_recursive([
    'customers' => [5732 => $customer], 'by_uid' => ['ATU77986468' => [5732]], 'by_tl_no' => ['210414' => [5732]], 'tl_no_by_customer' => [5732 => ['210414']],
    'branches' => [], 'branch_by_tl_address' => [], 'payments' => [], 'contacts' => [],
    'vies' => ['ATU77986468' => ['valid' => true, 'address' => "Erwin Schrödinger-Straße 9\nAT-2100 Korneuburg", 'checked_at' => '2026-09-01 04:57:16']], 'vies_pending' => [],
], $o);
$plan = C::plan([$address([])], [], $tenants);

// 1. Zieladresse feldweise.
$vies = ['street' => 'Erwin Schrödinger-Straße 9', 'zip' => '2100', 'city' => 'Korneuburg', 'country_code' => 'AT'];
trCheck(M::target($customer, $vies)['street'] === 'Erwin Schrödinger-Straße 9', 'Schreibweise VIES übernehmen');
trCheck(M::target(['street' => 'Steinamangererstraße 163', 'zip' => '7400', 'city' => 'Oberwart'], ['street' => 'STEINAMANGERERSTRASSE 163', 'zip' => '7400', 'city' => 'OBERWART', 'country_code' => 'AT'])['city'] === 'Oberwart', 'Nur Groß-/Kleinschreibung: WeConnect bleibt');
$it = M::target(['street' => 'Via Vittorio Veneto 106', 'zip' => '20091', 'city' => 'Bresso (MI)'], ['street' => 'VIA VITTORIO VENETO 106', 'zip' => '20091', 'city' => 'Bresso Mi', 'country_code' => 'IT']);
trCheck($it['street'] === 'Via Vittorio Veneto 106' && $it['city'] === 'Bresso (MI)', 'Italien: Provinz am VIES-Ort ignorieren, Großschreibung nicht übernehmen '.json_encode($it));
trCheck(M::hasProvinceSuffix('Ora .Auer. Bz', 'IT') && M::hasProvinceSuffix('Milano (MI)', 'IT') && !M::hasProvinceSuffix('Milano', 'IT') && !M::hasProvinceSuffix('Krems an der Do', 'AT'), 'Provinzkennung nur Italien');
trCheck(M::target(['street' => '', 'zip' => '', 'city' => ''], $vies) === $vies, 'Leere WeConnect-Felder werden mit VIES aufgefüllt');

// 2. Fall TL 210414: Schreibweise + Zahlungsziel + Matchcode → Regel.
$row = C::compare($plan, $state($customer))[0];
$p = $row['payload'];
trCheck($row['category'] === 'rule' && C::CATEGORIES['rule'] === 'Unstrittig' && $p['plan']['rule'] === C::RULE_SPELLING_FILL, '210414: Rubrik „Unstrittig“ erwartet '.json_encode([$row['category'], $p['plan'], $p['reasons']]));
trCheck($p['differences']['street'] === ['wc' => 'Erwin Schrödinger Str 9', 'tl' => 'Erwin Schrödinger-Straße 9'], '210414: Straße in VIES-Schreibweise '.json_encode($p['differences']));
trCheck($p['differences']['payment_days'] === ['wc' => '', 'tl' => '15'] && $p['differences']['match_code'] === ['wc' => '', 'tl' => 'ACS CHEM KORNEUBURG'], '210414: Zahlungsziel und Matchcode auffüllen');

// 3. Nur Groß-/Kleinschreibung anders: keine Adressänderung, Regel (Auffüllen).
$row = C::compare($plan, $state(['street' => 'ERWIN SCHRÖDINGER-STRASSE 9'] + $customer, ['vies' => ['ATU77986468' => ['address' => "ERWIN SCHRÖDINGER-STRASSE 9\nAT-2100 KORNEUBURG"]]]))[0];
trCheck(!isset($row['payload']['differences']['street']) && !isset($row['payload']['differences']['city']) && $row['payload']['plan']['rule'] === C::RULE_SPELLING_FILL, 'Groß-/Kleinschreibung: WeConnect bleibt '.json_encode($row['payload']['differences']));

// 3b. Ansprechpartner-Abweichung mit Notiz (Abteilung anders) gehört zur Regel (Nutzer 19.11.2026).
$tlContact = ['address_id' => '48FE5D02-A007-46F9-AF2C-E38B83410E59', 'first_name' => 'Yusuf', 'last_name' => 'Muster', 'email' => 'y.muster@example.test', 'phone' => '', 'mobile' => '', 'responsible_for' => 'Projektentwicklung'];
$planWithContact = C::plan([$address([])], [$tlContact], $tenants);
$row = C::compare($planWithContact, $state($customer, ['contacts' => [5732 => [['first_name' => 'Yusuf', 'last_name' => 'Muster', 'email' => 'y.muster@example.test', 'position' => '', 'phone' => '', 'mobile' => '', 'department' => 'Einkauf']]]]))[0];
$notes = array_filter(C::contactPairs($row['payload']['details']['tl'], [['first_name' => 'Yusuf', 'last_name' => 'Muster', 'email' => 'y.muster@example.test', 'position' => '', 'phone' => '', 'mobile' => '', 'department' => 'Einkauf']]), static fn(array $p): bool => $p['status'] === 'both' && $p['plan']['differences'] !== []);
trCheck($notes !== [] && $row['payload']['plan']['rule'] === C::RULE_SPELLING_FILL, 'Notiz-Abweichung beim Ansprechpartner: Regel '.json_encode([count($notes), $row['payload']['plan']['rule']]));

// 4. Nicht unter der Regel: Überschreiben (Name, Zahlungsziel), inhaltlich andere Adresse trotz VIES-Wert, neue Niederlassung.
// Firmenname und Zahlungsziel aus TL überschreiben (Nutzer 19.11.2026) → weiterhin „Unstrittig“.
$row = C::compare($plan, $state(['name' => 'ACS Chemie'] + $customer))[0];
trCheck($row['category'] === 'rule' && $row['payload']['differences']['name'] === ['wc' => 'ACS Chemie', 'tl' => 'ACS Chem GmbH'], 'Name aus TL: Unstrittig');
$row = C::compare($plan, $state($customer, ['payments' => [1 => [5732 => ['days' => 30, 'tiers' => []]]]]))[0];
trCheck($row['category'] === 'rule' && $row['payload']['differences']['payment_days'] === ['wc' => '30', 'tl' => '15'], 'Zahlungsziel aus TL: Unstrittig');
// UID-Abweichung bleibt „Ändern“.
trCheck(!C::onlySpellingAndFill(['uid' => ['wc' => 'ATU1', 'tl' => 'ATU2']], []), 'UID überschreiben: keine Regel');
trCheck(!C::onlySpellingAndFill(['city' => ['wc' => 'Hart bei Graz', 'tl' => 'Hart b.Graz']], []), 'VIES-Kürzel ist keine Schreibweise');
trCheck(!C::onlySpellingAndFill(['street' => ['wc' => 'Werner von Siemens Straße 7', 'tl' => 'Siemensstraße 7']], []), 'Andere Straße ist keine Schreibweise');
trCheck(!C::onlySpellingAndFill([], [['status' => 'new', 'differences' => []]]), 'Neue Niederlassung: keine Regel');
trCheck(C::onlySpellingAndFill(['street' => ['wc' => 'Bahnhofstr. 3', 'tl' => 'Bahnhofstraße 3'], 'match_code' => ['wc' => 'ALT', 'tl' => 'NEU']], [['status' => 'change', 'differences' => ['match_code' => ['wc' => '', 'tl' => 'X']]]]), 'Schreibweise + Matchcode (auch Niederlassung)');
// Ohne VIES-Adresse (DE) keine Regel.
$de = C::plan([$address(['uid' => 'DE115309545', 'country' => 'DE'])], [], $tenants);
$row = C::compare($de, $state(['uid' => 'DE115309545', 'country_code' => 'DE'] + $customer, ['by_uid' => ['DE115309545' => [5732]]]))[0];
trCheck($row['payload']['plan']['rule'] === '', 'Ohne VIES-Adresse keine Regel');

// 5. Matchcode erst mit Migration 525: ohne WeConnect-Feld keine Abweichung, unverändert bleibt „same“.
$withoutColumn = $customer; unset($withoutColumn['match_code']);
$row = C::compare($plan, $state(['street' => 'Erwin Schrödinger-Straße 9'] + $withoutColumn, ['payments' => [1 => [5732 => ['days' => 15, 'tiers' => []]]]]))[0];
trCheck($row['category'] === 'same' && !isset($row['payload']['differences']['match_code']), 'Ohne Spalte kein Matchcode-Vergleich '.json_encode($row['payload']['differences']));
$row = C::compare($plan, $state(['street' => 'Erwin Schrödinger-Straße 9', 'match_code' => 'ACS CHEM KORNEUBURG'] + $customer, ['payments' => [1 => [5732 => ['days' => 15, 'tiers' => []]]]]))[0];
trCheck($row['category'] === 'same', 'Gleicher Matchcode: unverändert');

// 6. Detailzeile: Matchcode TL ↔ WeConnect.
$pairs = C::addressPairs($p['details']['tl'], $p['details']['wc']);
$rows = C::fieldRows($pairs[0], '210414');
$match = array_values(array_filter($rows, static fn(array $r): bool => $r['label'] === 'Match-Code'))[0] ?? null;
trCheck($match !== null && $match['tl'] === 'ACS CHEM KORNEUBURG' && $match['wc'] === '' && $match['different'], 'Detailzeile Matchcode '.json_encode($match));

// 7. TL 209367: WeConnect-Hauptadresse falsch, TL = VIES, WeConnect-Niederlassung = VIES → Niederlassung wird Hauptadresse,
// bisherige Hauptadresse und TL-Niederlassung an derselben Adresse ergeben nur eine Niederlassung (Nutzer 19.11.2026).
$cf = static fn(array $o): array => $address($o + ['tl_no' => '209367', 'uid' => 'ATU64410444', 'name1' => 'CF Austria GmbH', 'match_code' => 'CF']);
$cfPlan = C::plan([$cf(['address_id' => 'M1', 'street' => 'Kärntner Straße 6', 'zip' => '8770', 'city' => 'St. Michael']),
    $cf(['address_id' => 'B1', 'street' => 'Tragösser Straße 109', 'zip' => '8600', 'city' => 'Bruck an der Mur', 'fibu_locked' => 1])], [], $tenants);
$cfCustomer = ['name' => 'CF Austria GmbH', 'name_addition' => '', 'street' => 'Tragösser Straße 109', 'zip' => '8600', 'city' => 'Bruck an der Mur', 'country_code' => 'AT', 'uid' => 'ATU64410444', 'private' => false, 'match_code' => ''];
$cfState = ['customers' => [1058 => $cfCustomer], 'by_uid' => [], 'by_tl_no' => ['209367' => [1058]], 'tl_no_by_customer' => [1058 => ['209367']], 'branch_by_tl_address' => [], 'payments' => [], 'contacts' => [], 'vies_pending' => [],
    'branches' => [1058 => [['id' => 948, 'name' => 'CF Austria GmbH – Kapfenberg', 'name_addition' => '', 'street' => 'Tragösser Straße 109', 'zip' => '8605', 'city' => 'Kapfenberg', 'country_code' => 'AT'],
        ['id' => 949, 'name' => 'CF Austria GmbH – St. Michael', 'name_addition' => '', 'street' => 'Kärntner Straße 6', 'zip' => '8770', 'city' => 'St. Michael', 'country_code' => 'AT']]],
    'vies' => ['ATU64410444' => ['valid' => true, 'address' => "Kärntner Straße 6\nAT-8770 St.Michael/Stmk.", 'checked_at' => '2026-09-01 00:52:02']]];
$row = C::compare($cfPlan, $cfState)[0];
$cp = $row['payload'];
trCheck($row['category'] === 'vies' && $cp['plan']['promote_branch_id'] === 949 && str_contains($cp['plan']['promote_branch_name'], 'St. Michael'), '209367: Niederlassung 949 wird Hauptadresse '.json_encode($cp['plan']));
trCheck($cp['differences']['street']['tl'] === 'Kärntner Straße 6', '209367: Hauptadresse = VIES');
$open = array_values(array_filter($cp['branches'], static fn(array $b): bool => $b['status'] !== 'same'));
trCheck(count($open) === 1 && $open[0]['tl']['address_id'] === 'B1' && !empty($open[0]['wc_main']), '209367: nur eine neue Niederlassung Bruck, TL-verknüpft '.json_encode($open));
// TL-Niederlassung an der übernommenen WeConnect-Niederlassung ist keine eigene Niederlassung.
$cfState['branch_by_tl_address'] = ['M2' => 949];
$cfPlan2 = C::plan([$cf(['address_id' => 'M2', 'street' => 'Kärntner Straße 6', 'zip' => '8770', 'city' => 'St. Michael', 'fibu_locked' => 1]),
    $cf(['address_id' => 'X1', 'street' => 'Tragösser Straße 109', 'zip' => '8600', 'city' => 'Bruck an der Mur'])], [], $tenants);
$cp2 = C::compare($cfPlan2, $cfState)[0]['payload'];
$promotedRow = array_values(array_filter($cp2['branches'], static fn(array $b): bool => ($b['role'] ?? '') === 'promoted'));
$open2 = array_values(array_filter($cp2['branches'], static fn(array $b): bool => $b['status'] !== 'same'));
trCheck($cp2['plan']['promote_branch_id'] === 949 && count($promotedRow) === 1 && $promotedRow[0]['status'] === 'same', 'TL-Niederlassung an übernommener Niederlassung: keine neue Niederlassung '.json_encode($cp2['branches']));
trCheck(count($open2) === 1 && ($open2[0]['role'] ?? '') === 'tl_main' && !empty($open2[0]['wc_main']), 'TL-Hauptadresse = bisherige WC-Hauptadresse: eine Niederlassung '.json_encode($open2));
// Ohne passende Niederlassung: wie bisher (keine Übernahme).
$cfState['branches'][1058] = [$cfState['branches'][1058][0]];
trCheck(!isset(C::compare($cfPlan, $cfState)[0]['payload']['plan']['promote_branch_id']), 'Ohne Niederlassung an der VIES-Adresse keine Übernahme');

// 8. Neue Unternehmen (Nutzer 19.11.2026): UID laut VIES ungültig → Prüffall; Dubletten-Verdacht (gleicher Name ohne
// Rechtsform oder gleiche Straße + PLZ, andere UID) → Prüffall mit Hinweis auf das ähnliche Unternehmen.
$newPlan = C::plan([$address(['tl_no' => '300001', 'uid' => 'ATU99999999', 'name1' => 'Ganz Neu GmbH', 'street' => 'Neuweg 1', 'zip' => '1010', 'city' => 'Wien'])], [], $tenants);
$base = ['customers' => [5732 => $customer], 'by_uid' => [], 'by_tl_no' => [], 'tl_no_by_customer' => [], 'branches' => [], 'branch_by_tl_address' => [], 'payments' => [], 'contacts' => [], 'vies_pending' => []];
$row = C::compare($newPlan, $base + ['vies' => ['ATU99999999' => ['valid' => true, 'address' => "Neuweg 1\nAT-1010 Wien", 'checked_at' => '2026-11-19 08:00:00']]])[0];
trCheck($row['category'] === 'new' && $row['payload']['similar'] === [], 'Neu ohne Auffälligkeit bleibt „Neu“ '.json_encode($row['payload']['reasons']));
$row = C::compare($newPlan, $base + ['vies' => ['ATU99999999' => ['valid' => false, 'address' => '', 'checked_at' => '2026-11-19 08:00:00']]])[0];
trCheck($row['category'] === 'review' && in_array('UID laut VIES ungültig.', $row['payload']['reasons'], true), 'UID ungültig → Prüffall');
$dupName = C::plan([$address(['tl_no' => '300002', 'uid' => 'DE123456789', 'name1' => 'ACS CHEM SRL', 'street' => 'Andere Straße 5', 'zip' => '80331', 'city' => 'München', 'country' => 'DE'])], [], $tenants);
$row = C::compare($dupName, $base + ['vies' => []])[0];
trCheck($row['category'] === 'review' && ($row['payload']['similar'][0]['id'] ?? 0) === 5732 && $row['payload']['similar'][0]['match'] === 'gleicher Name', 'Gleicher Name ohne Rechtsform → Dubletten-Verdacht '.json_encode($row['payload']['similar']));
$dupAddr = C::plan([$address(['tl_no' => '300003', 'uid' => 'ATU88888888', 'name1' => 'Nachbar GmbH', 'street' => 'Erwin-Schrödinger-Strasse 9', 'zip' => '2100', 'city' => 'Korneuburg'])], [], $tenants);
$row = C::compare($dupAddr, $base + ['vies' => []])[0];
trCheck($row['category'] === 'review' && $row['payload']['similar'][0]['match'] === 'gleiche Adresse', 'Gleiche Straße + PLZ → Dubletten-Verdacht '.json_encode($row['payload']['similar']));
trCheck(C::companyKey('Kühne + Nagel Gesellschaft m.b.H.') === C::companyKey('KÜHNE + NAGEL AG') && C::companyKey('AG') === '', 'Namensschlüssel ohne Rechtsform');

// 9. Kontakte ohne Namen und ohne E-Mail werden nicht importiert (Nutzer 19.11.2026): weder „fehlt“ noch Gegenüberstellung.
$emptyContact = ['address_id' => '48FE5D02-A007-46F9-AF2C-E38B83410E59', 'first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '+43 1 000', 'mobile' => '', 'responsible_for' => '', 'is_dunning_default' => 1];
$row = C::compare(C::plan([$address([])], [$emptyContact], $tenants), $state($customer))[0];
trCheck($row['payload']['missing_contacts'] === [] && C::contactPairs($row['payload']['details']['tl'], []) === [], 'Kontakt ohne Name und E-Mail wird nicht übernommen');

echo "Translogica-Regel Schreibweise VIES + Auffüllen und Matchcode: Zieladresse, Regel, Ausnahmen, Matchcode-Vergleich und Detailzeile passed\n";
