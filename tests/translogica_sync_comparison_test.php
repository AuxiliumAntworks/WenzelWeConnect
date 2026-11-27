<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\TranslogicaSyncComparison as C;

function tlCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

const WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
const GM = '392E806A-FD8A-41DE-A6BE-3809A3CE3055';
$tenants = [WZ => 1, GM => 2];
$address = static fn(array $o): array => $o + [
    'cfg_company_id' => WZ, 'tl_no' => '1000', 'address_id' => strtolower('{'.bin2hex(random_bytes(4)).'-0000-0000-0000-000000000000}'),
    'match_code' => 'X', 'name1' => 'Muster GmbH', 'name2' => '', 'street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz',
    'country' => 'AT', 'eu' => 1, 'uid' => 'ATU 1234 5678', 'allocation_type' => 0, 'fibu_locked' => 0, 'invoices' => 3,
    'last_invoice' => '2026-10-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
    'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0,
];
$wc = static fn(array $o = []): array => array_replace_recursive([
    'customers' => [], 'by_uid' => [], 'by_tl_no' => [], 'tl_no_by_customer' => [], 'branches' => [], 'branch_by_tl_address' => [], 'payments' => [], 'contacts' => [],
], $o);
$customer = ['name' => 'Muster GmbH', 'name_addition' => '', 'street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz', 'country_code' => 'AT', 'uid' => 'ATU12345678', 'private' => false];

// 1. Hauptadresse = FiBu-freigegeben, weitere verrechnete = Niederlassungen; unverrechnete Nicht-Hauptadressen entfallen.
$main = $address(['address_id' => 'A-MAIN', 'name1' => 'Muster GmbH']);
$branch = $address(['address_id' => 'A-BR', 'name1' => 'Muster GmbH Linz', 'fibu_locked' => 1, 'street' => 'Linzer Str. 2', 'zip' => '4020', 'city' => 'Linz']);
$unbilled = $address(['address_id' => 'A-OLD', 'fibu_locked' => 1, 'invoices' => 0]);
$plan = C::plan([$main, $branch, $unbilled], [['address_id' => '{a-main}', 'first_name' => 'Eva', 'last_name' => 'Neu', 'email' => 'Eva@Muster.at', 'phone' => '', 'mobile' => '', 'responsible_for' => '']], $tenants);
tlCheck(count($plan) === 1 && $plan[0]['main']['address_id'] === 'A-MAIN' && count($plan[0]['branches']) === 1 && $plan[0]['branches'][0]['address_id'] === 'A-BR', 'Hauptadresse/Niederlassung nach FiBu-Freigabe');
tlCheck($plan[0]['main']['uid'] === 'ATU12345678' && count($plan[0]['main']['contacts']) === 1, 'UID-Normalisierung und Kontaktzuordnung über GUID ohne Klammern/Großschreibung');

// 2. Hauptadresse ohne Rechnung bleibt Hauptadresse, wenn Niederlassungen verrechnet sind (Entscheidung 13).
$plan2 = C::plan([$address(['address_id' => 'B-MAIN', 'tl_no' => '2000', 'invoices' => 0]), $address(['address_id' => 'B-BR', 'tl_no' => '2000', 'fibu_locked' => 1])], [], $tenants);
tlCheck($plan2[0]['main']['address_id'] === 'B-MAIN' && $plan2[0]['main_note'] !== '' && count($plan2[0]['branches']) === 1, 'Unverrechnete Hauptadresse bleibt Hauptadresse');

// 3. Keine eindeutige Hauptadresse → Prüffall; Gruppen ohne Rechnung entfallen; unbekannte Firma entfällt.
$plan3 = C::plan([
    $address(['address_id' => 'C1', 'tl_no' => '3000', 'fibu_locked' => 1]), $address(['address_id' => 'C2', 'tl_no' => '3000', 'fibu_locked' => 1]),
    $address(['address_id' => 'D1', 'tl_no' => '4000', 'invoices' => 0]),
    $address(['address_id' => 'E1', 'tl_no' => '5000', 'cfg_company_id' => 'FFFFFFFF-0000-0000-0000-000000000000']),
], [], $tenants);
tlCheck(count($plan3) === 1 && $plan3[0]['unclear_main'] && count($plan3[0]['branches']) === 2, 'Unklare Hauptadresse, keine Rechnung, fremde Firma');
$rows3 = C::compare($plan3, $wc());
tlCheck($rows3[0]['category'] === 'review' && str_contains($rows3[0]['payload']['reasons'][0], 'Hauptadresse'), 'Unklare Hauptadresse ist Prüffall');

// 4. Neu (kein Treffer) inkl. aller Ansprechpartner als fehlend.
$rows = C::compare($plan, $wc());
tlCheck($rows[0]['category'] === 'new' && $rows[0]['match_type'] === 'none' && count($rows[0]['payload']['missing_contacts']) === 1, 'Neu ohne Treffer');

// 5. Treffer über TL-Nummer, alles gleich → Unverändert (Kontakt über E-Mail ohne Groß/Klein, Niederlassung über GUID-Verknüpfung).
$same = $wc([
    'customers' => [7 => $customer], 'by_tl_no' => ['1000' => [7]], 'tl_no_by_customer' => [7 => ['1000']],
    'branches' => [7 => [['id' => 70, 'name' => 'Muster GmbH Linz', 'name_addition' => '', 'street' => 'Linzer Str. 2', 'zip' => '4020', 'city' => 'Linz', 'country_code' => 'AT']]],
    'branch_by_tl_address' => ['A-BR' => 70], 'payments' => [1 => [7 => ['days' => 30, 'tiers' => []]]],
    'contacts' => [7 => [['first_name' => 'Eva', 'last_name' => 'Neu', 'email' => 'eva@muster.at']]],
]);
$rows = C::compare($plan, $same);
tlCheck($rows[0]['category'] === 'same' && $rows[0]['match_type'] === 'tl_no' && $rows[0]['customer_id'] === 7, 'Unverändert über TL-Nummer: '.json_encode($rows[0]['payload']['differences']));

// 6. Abweichungen: Straße, Zahlungsziel, Land-Altkürzel → Ändern.
$changed = $same; $changed['customers'][7]['street'] = 'Hauptstrasse 1'; $changed['customers'][7]['country_code'] = 'A'; $changed['payments'][1][7]['days'] = 45;
$rows = C::compare($plan, $changed);
$diff = $rows[0]['payload']['differences'];
tlCheck($rows[0]['category'] === 'change' && $diff['street']['tl'] === 'Hauptstraße 1' && $diff['country_code'] === ['wc' => 'A', 'tl' => 'AT'] && $diff['payment_days'] === ['wc' => '45', 'tl' => '30'], 'Ändern mit Feldabweichungen');
// Zahlungsbedingungen je Mandant: anderer Mandant ohne Wert zeigt eigene Abweichung.
$gmPlan = C::plan([$address(['cfg_company_id' => GM, 'address_id' => 'G1'])], [], $tenants);
$rows = C::compare($gmPlan, $same);
tlCheck($rows[0]['tenant_id'] === 2 && $rows[0]['payload']['differences']['payment_days'] === ['wc' => '', 'tl' => '30'], 'Zahlungsbedingung je Mandant');

// 7. Treffer nur über UID mit abweichender alter TL-Nummer → Prüffall (Entscheidung 12).
$uidOnly = $wc(['customers' => [8 => $customer], 'by_uid' => ['ATU12345678' => [8]], 'tl_no_by_customer' => [8 => ['999']]]);
$rows = C::compare($plan, $uidOnly);
tlCheck($rows[0]['category'] === 'review' && $rows[0]['match_type'] === 'uid' && $rows[0]['payload']['differences']['tl_no'] === ['wc' => '999', 'tl' => '1000'], 'Abweichende alte TL-Nummer ist Prüffall');
// Ohne alte TL-Nummer → Ändern (TL-Nummer ergänzen).
$rows = C::compare($plan, $wc(['customers' => [8 => $customer], 'by_uid' => ['ATU12345678' => [8]], 'payments' => [1 => [8 => ['days' => 30, 'tiers' => []]]], 'contacts' => [8 => [['first_name' => 'Eva', 'last_name' => 'Neu', 'email' => '']]]]));
tlCheck($rows[0]['category'] === 'change' && $rows[0]['payload']['differences']['tl_no'] === ['wc' => '', 'tl' => '1000'] && $rows[0]['payload']['missing_contacts'] !== [], 'UID-Treffer ergänzt TL-Nummer; Kontakt mit E-Mail fehlt trotz Namensgleichheit');

// 8. TL-Nummer mehreren Unternehmen zugeordnet bzw. abweichende UID → Prüffall.
$rows = C::compare($plan, $wc(['customers' => [7 => $customer, 9 => $customer], 'by_tl_no' => ['1000' => [7, 9]]]));
tlCheck($rows[0]['category'] === 'review' && $rows[0]['customer_id'] === null, 'TL-Nummer mehrfach zugeordnet');
$rows = C::compare($plan, $wc(['customers' => [7 => ['uid' => 'ATU99999999'] + $customer], 'by_tl_no' => ['1000' => [7]]]));
tlCheck($rows[0]['category'] === 'review' && str_contains(implode(' ', $rows[0]['payload']['reasons']), 'UID in WeConnect'), 'Abweichende UID bei TL-Treffer');
// Dieselbe TL-Nummer mit anderer UID bei anderer Firma (WeCombi-Konflikt).
$rows = C::compare(C::plan([$main, $address(['cfg_company_id' => GM, 'uid' => 'DE111'])], [], $tenants), $wc());
tlCheck($rows[0]['category'] === 'review' && $rows[1]['category'] === 'review', 'TL-Nummer mit anderer UID bei anderer Firma');

// 9. Zahlungsbedingungen: Monatsende und Titelwiderspruch → Prüffall; Skonto korrekt.
$p = C::payment(C::plan([$address(['pay_title' => 'Am 15. des Folgemonats', 'pay_net_days' => 0, 'pay_end_of_month' => 1, 'pay_days_after_month' => 15])], [], $tenants)[0]['main']);
tlCheck(str_contains($p['review'], 'nicht abbildbar'), 'Monatsende ist Prüffall');
$p = C::payment(C::plan([$address(['pay_title' => '20 Tage 2,5% Skonto', 'pay_net_days' => 45, 'pay_d1_days' => 20, 'pay_d1_rate' => 2.5])], [], $tenants)[0]['main']);
tlCheck(str_contains($p['review'], 'passt nicht'), 'Titel-Zahlen-Widerspruch ist Prüffall');
$p = C::payment(C::plan([$address(['pay_title' => '14 Tage 3 % Skonto; 45 Tage netto', 'pay_net_days' => 45, 'pay_d1_days' => 14, 'pay_d1_rate' => 3])], [], $tenants)[0]['main']);
tlCheck($p['review'] === '' && $p['days'] === 45 && $p['tiers'] === [['days' => 14, 'percent' => '3']], 'Skonto-Bedingung passt');
tlCheck(C::titleMatches('0 Tage netto, sofort fällig', 0, []) && C::titleMatches('Fällig bei Rechnungserhalt', 5, []) && C::titleMatches('30 Tage netto', 30, []), 'Titelprüfung Grundfälle');
tlCheck(!C::titleMatches('30 Tage netto', 45, []), 'Titelprüfung erkennt falsche Netto-Tage');

// 10. UID fehlt (EU, keine Privatperson) → Prüffall; Privatperson ohne UID → kein Prüffall.
$rows = C::compare(C::plan([$address(['uid' => ''])], [], $tenants), $wc());
tlCheck($rows[0]['category'] === 'review', 'Fehlende UID im EU-Land');
$rows = C::compare(C::plan([$address(['uid' => '', 'allocation_type' => 2])], [], $tenants), $wc());
tlCheck($rows[0]['category'] === 'new' && $rows[0]['payload']['private'] === true, 'Privatperson ohne UID');

// 11. Detailansicht (19.11.2026): alle TL-Adressen inkl. nicht übernommener, Kontakte, Zahlungsfelder und WeConnect-Stand.
$rows = C::compare($plan, $same);
$details = $rows[0]['payload']['details'];
tlCheck(array_column($details['tl'], 'role') === ['main', 'branch', 'other'] && array_column($details['tl'], 'address_id') === ['A-MAIN', 'A-BR', 'A-OLD'], 'Details: alle TL-Adressen mit Rolle');
tlCheck($details['tl'][0]['match_code'] === 'X' && $details['tl'][0]['pay_title'] === '30 Tage netto' && $details['tl'][1]['fibu_locked'] === true && $details['tl'][0]['contacts'][0]['email'] === 'Eva@Muster.at', 'Details: TL-Felder und Kontakte');
tlCheck($details['wc']['id'] === 7 && $details['wc']['street'] === 'Hauptstraße 1' && $details['wc']['tl_numbers'] === ['1000'] && $details['wc']['payment_days'] === '30' && count($details['wc']['branches']) === 1 && count($details['wc']['contacts']) === 1 && $details['wc_candidates'] === [], 'Details: WeConnect-Stand');
tlCheck($rows[0]['category'] === 'same' && $plan[0]['others'][0]['address_id'] === 'A-OLD', 'Details ändern weder Kategorie noch Planung');
$rows = C::compare($plan, $wc());
tlCheck($rows[0]['payload']['details']['wc'] === null && count($rows[0]['payload']['details']['tl']) === 3, 'Details ohne WeConnect-Treffer');
$multi = $wc(['customers' => [7 => $customer, 8 => ['name' => 'Muster AG'] + $customer], 'by_tl_no' => ['1000' => [7, 8]]]);
$rows = C::compare($plan, $multi);
tlCheck($rows[0]['payload']['details']['wc'] === null && array_column($rows[0]['payload']['details']['wc_candidates'], 'id') === [7, 8], 'Details: mehrere zugeordnete Unternehmen');

// 12. Gegenüberstellung der Ansprechpartner (19.11.2026): E-Mail vor Name, Telefon nur Ziffern, Duplikate, nur TL / nur WC.
$tlContact = static fn(array $o): array => $o + ['first_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'mobile' => '', 'responsible_for' => ''];
$tlAddresses = [
    ['role' => 'main', 'name1' => 'Muster GmbH', 'city' => 'Graz', 'contacts' => [
        $tlContact(['first_name' => 'Eva', 'last_name' => 'Neu', 'email' => 'Eva@Muster.at', 'phone' => '+43 316 123']),
        $tlContact(['first_name' => 'Karl', 'last_name' => 'Ohne', 'phone' => '0316 1']),
        $tlContact(['first_name' => 'Nur', 'last_name' => 'TL', 'email' => 'nur@tl.at']),
    ]],
    ['role' => 'branch', 'name1' => 'Muster Linz', 'city' => 'Linz', 'contacts' => [$tlContact(['first_name' => 'Eva', 'last_name' => 'Neu', 'email' => 'eva@muster.at', 'phone' => '+43 316 123'])]],
];
$wcContacts = [
    ['first_name' => 'Eva', 'last_name' => 'Neu-Huber', 'email' => 'eva@muster.at', 'position' => '', 'phone' => '+43316123', 'mobile' => '+43 664 1'],
    ['first_name' => 'karl', 'last_name' => 'ohne', 'email' => '', 'position' => '', 'phone' => '0316 1', 'mobile' => ''],
    ['first_name' => 'Nur', 'last_name' => 'WC', 'email' => 'nur@wc.at', 'position' => 'Einkauf', 'phone' => '', 'mobile' => ''],
];
$pairs = C::contactPairs($tlAddresses, $wcContacts);
tlCheck(array_column($pairs, 'status') === ['both', 'both', 'tl_only', 'wc_only'], 'Kontaktpaare: Status '.json_encode(array_column($pairs, 'status')));
tlCheck($pairs[0]['different'] === ['name', 'mobile'] && $pairs[0]['addresses'] === ['Hauptadresse', 'Muster Linz, Linz'], 'Kontaktpaar über E-Mail: Name/Mobil abweichend, Telefon-Schreibweise gleich, TL-Duplikat zusammengefasst');
tlCheck($pairs[1]['different'] === [] && $pairs[1]['wc']['first_name'] === 'karl', 'Kontaktpaar ohne E-Mail über Namen');
tlCheck(C::contactPairs([], []) === [] && array_column(C::contactPairs($tlAddresses, []), 'status') === ['tl_only', 'tl_only', 'tl_only'], 'Kontaktpaare ohne WeConnect-Kontakte');

// 13. Auffüllplan je Kontakt (Nutzerentscheidung 19.11.2026): Zusatzfelder aus TL, Telefon 2, Niederlassung, Kategorie „Ändern“.
tlCheck($pairs[0]['plan']['fill'] === [] && array_keys($pairs[0]['plan']['differences']) === ['last_name'] && $pairs[0]['plan']['differences']['last_name']['tl'] === 'Neu', 'Kontaktpaar: abweichender Nachname als Abweichung, gleiches Telefon nichts: '.json_encode($pairs[0]['plan']));
tlCheck($pairs[2]['plan']['fill']['email'] === 'nur@tl.at' && $pairs[3]['plan'] === ['fill' => [], 'differences' => [], 'not_international' => []], 'Nur TL: Neuanlage geplant; nur WC: nichts');
$sourceContact = ['address_id' => '{a-br}', 'first_name' => 'Lina', 'last_name' => 'Lager', 'email' => 'lina@muster.at', 'phone' => '0732 1234', 'mobile' => '', 'phone_private' => '',
    'responsible_for' => 'Lager', 'salutation' => 'Frau', 'title' => '', 'language_culture' => 'de-AT', 'is_primary' => 0, 'is_invoice_contact' => 0, 'is_dunning_contact' => 1, 'is_cmr_contact' => 1, 'is_payment_advice_contact' => 0];
$planFill = C::plan([$main, $branch], [$sourceContact], $tenants);
$tlLina = $planFill[0]['branches'][0]['contacts'][0];
tlCheck($tlLina['salutation'] === 'frau' && $tlLina['language_code'] === 'de' && $tlLina['flags'] === ['is_dunning_contact', 'is_cmr_contact'] && !isset($tlLina['title']), 'TL-Kontakt mit Zusatzfeldern im Plan');
$wcLina = $wc(['customers' => [7 => $customer], 'by_tl_no' => ['1000' => [7]], 'branches' => [7 => [['id' => 55, 'name' => 'Muster GmbH Linz', 'name_addition' => '', 'street' => 'Linzer Str. 2', 'zip' => '4020', 'city' => 'Linz', 'country_code' => 'AT']]],
    'branch_by_tl_address' => ['A-BR' => 55], 'contacts' => [7 => [['first_name' => 'Lina', 'last_name' => 'Lager', 'email' => 'lina@muster.at', 'position' => '', 'phone' => '+43 732 9999', 'mobile' => '', 'salutation' => 'frau']]],
    'payments' => [1 => [7 => ['days' => 30, 'tiers' => []]]]]);
$rowsFill = C::compare($planFill, $wcLina);
$detailsTl = $rowsFill[0]['payload']['details']['tl'];
tlCheck(($detailsTl[1]['wc_branch_id'] ?? null) === 55 && !isset($detailsTl[0]['wc_branch_id']), 'Details: WeConnect-Niederlassung je TL-Adresse');
$linaPair = C::contactPairs($detailsTl, $rowsFill[0]['payload']['details']['wc']['contacts'])[0];
tlCheck($linaPair['plan']['fill'] === ['department' => 'Lager', 'language_code' => 'de', 'customer_address_id' => 55, 'is_dunning_contact' => 1, 'is_cmr_contact' => 1]
    && ($linaPair['plan']['differences']['phone']['text'] ?? '') === '0732 1234 (nicht international)', 'Auffüllplan: Abteilung, Sprache, Niederlassung, Zuständigkeiten; abweichendes Telefon als Abweichung '.json_encode($linaPair['plan']));
tlCheck($rowsFill[0]['category'] === 'change' && $rowsFill[0]['payload']['contact_updates'] === 1, 'Auffüllung zählt als Änderung '.$rowsFill[0]['category']);

// 14. Feldweise Gegenüberstellung je Adresspaar (19.11.2026): Haupt ↔ Unternehmen, Niederlassungen über Verknüpfung bzw. Straße+PLZ.
$rowsPairs = C::compare($plan, $same);
$d = $rowsPairs[0]['payload']['details'];
$d['wc']['branches'][] = ['id' => 71, 'name' => 'Muster Wien', 'name_addition' => '', 'street' => 'Wiener Str. 9', 'zip' => '1010', 'city' => 'Wien', 'country_code' => 'AT'];
$addressPairs = C::addressPairs($d['tl'], $d['wc']);
tlCheck(array_map(static fn(array $p): string => $p['kind'].':'.$p['status'], $addressPairs) === ['main:both', 'branch:both', 'branch:tl_only', 'branch:wc_only'], 'Adresspaare '.json_encode(array_map(static fn(array $p): string => $p['kind'].':'.$p['status'], $addressPairs)));
tlCheck($addressPairs[1]['wc']['id'] === 70 && $addressPairs[3]['wc']['id'] === 71, 'Niederlassung über TL-Adress-Verknüpfung, übrige WC-Niederlassung allein');
$fieldRows = array_column(C::fieldRows($addressPairs[0], '1000'), null, 'label');
tlCheck($fieldRows['UID']['tl'] === 'ATU12345678' && $fieldRows['UID']['wc'] === 'ATU12345678' && !$fieldRows['UID']['different'] && $fieldRows['Land']['tl'] === 'Österreich' && !$fieldRows['TL-Nummer']['different']
    && $fieldRows['Zahlungsziel (Tage netto)']['tl'] === '30' && !$fieldRows['Zahlungsziel (Tage netto)']['different'] && $fieldRows['Match-Code']['wc'] === '' && $fieldRows['WeConnect-ID']['wc'] === '7', 'Feldzeilen Hauptadresse gleich');
$changedWc = $d['wc']; $changedWc['street'] = 'Hauptstrasse 1'; $changedWc['payment_days'] = '45'; $changedWc['tl_numbers'] = ['999'];
$fieldRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $changedWc], '1000'), null, 'label');
tlCheck($fieldRows['Straße']['different'] && $fieldRows['Zahlungsziel (Tage netto)']['different'] && $fieldRows['TL-Nummer']['different'] && !$fieldRows['Name']['different'] && !$fieldRows['Match-Code']['different'], 'Feldzeilen markieren nur gemeinsame abweichende Felder');
$fieldRows = array_column(C::fieldRows($addressPairs[2], '1000'), null, 'label');
tlCheck($fieldRows['Straße']['wc'] === '' && !$fieldRows['Straße']['different'] && !isset($fieldRows['WeConnect-ID']), 'Nur-TL-Adresse ohne Markierung');
tlCheck(C::addressPairs([], null) === [] && C::addressPairs([], $d['wc'])[0]['status'] === 'wc_only', 'Adresspaare ohne TL-Hauptadresse');

// 15. VIES-Spalte der Hauptadresse (19.11.2026): VIES maßgeblich, Vergleich ohne Groß-/Kleinschreibung und „Straße/Str.“.
$viesOk = ['status' => 'ok', 'name' => 'MUSTER GMBH', 'checked_at' => '2026-11-19 10:00:00', 'address' => 'Hauptstrasse 1, 8010 Graz', 'fields' => ['street' => 'HAUPTSTRASSE 1', 'zip' => '8010', 'city' => 'GRAZ', 'country_code' => 'AT']];
$wcVies = $d['wc']; $wcVies['street'] = 'Andere Gasse 5'; $wcVies['name'] = 'Muster Holding';
$viesRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $wcVies], '1000', $viesOk), null, 'label');
tlCheck($viesRows['Straße']['vies'] === 'HAUPTSTRASSE 1' && !$viesRows['Straße']['tl_diff'] && $viesRows['Straße']['wc_diff'], 'VIES: Straße TL gleich (Schreibweise), WC abweichend');
tlCheck(!$viesRows['Name']['tl_diff'] && $viesRows['Name']['wc_diff'] && $viesRows['Ort']['vies'] === 'GRAZ' && !$viesRows['Ort']['different'] && $viesRows['Land']['vies'] === 'Österreich', 'VIES: Name/Ort/Land');
tlCheck($viesRows['UID']['vies'] === 'gültig' && $viesRows['VIES-Prüfung']['vies'] === '19.11.2026 10:00' && $viesRows['Match-Code']['vies'] === '', 'VIES: UID-Status und Prüfdatum');
$viesRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $wcVies], '1000', ['status' => 'pending']), null, 'label');
tlCheck($viesRows['Straße']['tl_diff'] && $viesRows['Straße']['wc_diff'] && $viesRows['UID']['vies'] === 'Prüfung ausstehend', 'Ohne VIES-Adresse Markierung TL ↔ WC');
$viesRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $d['wc']], '1000', ['status' => 'invalid', 'name' => '---']), null, 'label');
tlCheck($viesRows['UID']['tl_diff'] && $viesRows['UID']['vies'] === 'ungültig' && !$viesRows['Name']['different'], 'Ungültige UID markiert, Name ohne VIES-Name TL ↔ WC');
tlCheck(!isset(C::fieldRows($addressPairs[1], '1000', $viesOk)[0]['vies']) || C::fieldRows($addressPairs[1], '1000', $viesOk)[0]['vies'] === null, 'Niederlassungen ohne VIES-Spalte');
$viesPayload = C::compare(C::plan([$main], [], $tenants), $wc(['vies' => ['ATU12345678' => ['valid' => true, 'name' => 'Muster GmbH', 'address' => "Hauptstraße 1\n8010 Graz", 'checked_at' => '2026-11-19 10:00:00']]]))[0]['payload']['vies'];
tlCheck($viesPayload['status'] === 'ok' && $viesPayload['name'] === 'Muster GmbH' && $viesPayload['fields']['zip'] === '8010', 'Testlauf speichert VIES-Name und -Felder: '.json_encode($viesPayload));

// 16. „EU-Land“ (Nutzerauftrag 19.11.2026): WeConnect live aus der Länderzuordnung, Haupt- und Niederlassungen, San Marino bekannt.
$eu = ['AT', 'DE', 'IT'];
$euRows = array_column(C::fieldRows($addressPairs[0], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === 'ja' && $euRows['EU-Land']['wc'] === 'ja' && !$euRows['EU-Land']['different'], 'EU-Land Hauptadresse gleich');
$euRows = array_column(C::fieldRows($addressPairs[1], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === 'ja' && $euRows['EU-Land']['wc'] === 'ja' && !$euRows['EU-Land']['different'], 'EU-Land auch bei Niederlassungen');
$euRows = array_column(C::fieldRows($addressPairs[2], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === 'ja' && $euRows['EU-Land']['wc'] === '' && !$euRows['EU-Land']['different'], 'EU-Land nur TL ohne Markierung');
$euRows = array_column(C::fieldRows($addressPairs[3], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === '' && $euRows['EU-Land']['wc'] === 'ja' && !$euRows['EU-Land']['different'], 'EU-Land nur WeConnect ohne Markierung');
$wcCh = $d['wc']; $wcCh['country_code'] = 'CH';
$euRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $wcCh], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['wc'] === 'nein' && $euRows['EU-Land']['different'] && $euRows['Land']['different'], 'EU-Land abweichend markiert');
$wcEmpty = $d['wc']; $wcEmpty['country_code'] = '';
$euRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $d['tl'][0], 'wc' => $wcEmpty], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['wc'] === '' && !$euRows['EU-Land']['different'], 'WeConnect ohne Land: EU-Land leer, keine Markierung');
$tlSm = $d['tl'][0]; $tlSm['country'] = 'SM'; $tlSm['eu'] = true; $wcSm = $d['wc']; $wcSm['country_code'] = 'SM';
$euRows = array_column(C::fieldRows(['kind' => 'main', 'role' => 'main', 'status' => 'both', 'tl' => $tlSm, 'wc' => $wcSm], '1000', null, $eu), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === 'ja' && $euRows['EU-Land']['wc'] === 'nein' && !$euRows['EU-Land']['different'], 'San Marino: bekannte TL-Abweichung nicht markiert');
$euRows = array_column(C::fieldRows($addressPairs[0], '1000'), null, 'label');
tlCheck($euRows['EU-Land']['tl'] === 'ja' && $euRows['EU-Land']['wc'] === '' && !$euRows['EU-Land']['different'], 'Ohne Länderzuordnung bleibt WeConnect-Spalte leer');
$euRows = array_column(C::fieldRows($addressPairs[0], '1000', $viesOk, $eu), null, 'label');
tlCheck($euRows['EU-Land']['wc'] === 'ja' && $euRows['EU-Land']['vies'] === '' && !$euRows['EU-Land']['different'], 'EU-Land mit VIES-Spalte');
$pdoEu = new PDO('sqlite::memory:');
$pdoEu->exec('CREATE TABLE freight_countries (id INTEGER PRIMARY KEY, country_code TEXT, is_eu INTEGER)');
$pdoEu->exec("INSERT INTO freight_countries (country_code, is_eu) VALUES ('de', 1), ('AT', 1), ('CH', 0), ('SM', 0), ('', 1)");
tlCheck(\App\Services\CountryEuMembership::codes($pdoEu) === ['AT', 'DE'], 'CountryEuMembership liest EU-Länder aus freight_countries: '.json_encode(\App\Services\CountryEuMembership::codes($pdoEu)));

echo "Translogica-Abgleich: Haupt-/Niederlassung, Zuordnung TL-Nr./UID, Kategorien, Zahlung je Mandant, Prüffälle, fehlende Kontakte, Detaildaten, Gegenüberstellung und Auffüllplan der Ansprechpartner sowie feldweise Adressgegenüberstellung mit VIES und EU-Land geprüft.\n";
