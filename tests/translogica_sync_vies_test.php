<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Translogica-Abgleich mit VIES (Nutzerentscheidungen Nr. 21–27, 18./19.11.2026, _docs/translogica-datenmodell.md).
use App\Services\TranslogicaSyncComparison as C;
use App\Services\TranslogicaViesMatch as M;

function tvCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

const TV_WZ = '9F5BD0BA-BECD-457A-8FD2-FC51F23D4C96';
$tenants = [TV_WZ => 1];
$address = static fn(array $o): array => $o + [
    'cfg_company_id' => TV_WZ, 'tl_no' => '1000', 'address_id' => 'A-'.bin2hex(random_bytes(4)),
    'match_code' => 'X', 'name1' => 'Agrana Stärke GmbH', 'name2' => '', 'street' => 'Conrathstrasse 7', 'zip' => '3950', 'city' => 'Gmünd',
    'country' => 'AT', 'eu' => 1, 'uid' => 'ATU58198337', 'allocation_type' => 0, 'fibu_locked' => 0, 'invoices' => 10,
    'last_invoice' => '2026-10-01', 'pay_title' => '30 Tage netto', 'pay_net_days' => 30, 'pay_net_months' => 0, 'pay_end_of_month' => 0,
    'pay_days_after_month' => 0, 'pay_d1_days' => 0, 'pay_d1_rate' => 0, 'pay_d2_days' => 0, 'pay_d2_rate' => 0, 'pay_immediately' => 0,
];
$wc = static fn(array $o = []): array => array_replace_recursive([
    'customers' => [], 'by_uid' => [], 'by_tl_no' => [], 'tl_no_by_customer' => [], 'branches' => [], 'branch_by_tl_address' => [],
    'payments' => [], 'contacts' => [], 'vies' => [], 'vies_pending' => [],
], $o);
$vies = static fn(string $address, bool $valid = true): array => ['valid' => $valid, 'address' => $address, 'checked_at' => '2026-11-19 08:00:00'];
$wien = ['name' => 'AGRANA Stärke GmbH', 'name_addition' => '', 'street' => 'Friedrich-Wilhelm-Raiffeisen-Platz 1', 'zip' => '1020', 'city' => 'Wien', 'country_code' => 'AT', 'uid' => 'ATU58198337', 'private' => false];
$extra = static fn(array $row, string $role): ?array => array_values(array_filter($row['payload']['branches'], static fn(array $b): bool => ($b['role'] ?? '') === $role))[0] ?? null;

// 1. Reine Vergleichslogik.
tvCheck(M::addressExpected('ATU1') && M::addressExpected('EL123') && !M::addressExpected('DE123') && !M::addressExpected('ESX1') && !M::addressExpected('CHE123') && !M::addressExpected(''), 'VIES-Adressländer');
$parsed = M::parse("Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien", 'ATU58198337');
tvCheck($parsed['ok'] && $parsed['fields'] === ['street' => 'Friedrich-Wilhelm-Raiffeisen-Platz 1', 'zip' => '1020', 'city' => 'Wien', 'country_code' => 'AT'], 'VIES-Adresse zerlegen: '.json_encode($parsed));
tvCheck(!M::parse('ΘΕΡΜΗ ΑΓΡΟΤ', 'EL800471647')['ok'], 'Nicht zerlegbare VIES-Adresse');
tvCheck(M::same(['street' => 'Sluisjesdijk 175', 'zip' => '3087AG', 'city' => 'Rotterdam'], ['street' => 'SLUISJESDIJK 00175', 'zip' => '3087AG', 'city' => 'ROTTERDAM']), 'Führende Nullen/Großschreibung gleich');
tvCheck(M::same(['street' => 'Conrathstrasse 7', 'zip' => '3950', 'city' => 'Gmünd'], ['street' => 'Conrathstraße 7', 'zip' => '3950', 'city' => 'Gmünd']), 'ß/ss gleich');
tvCheck(!M::same(['street' => 'Conrathstrasse 7', 'zip' => '3950', 'city' => 'Gmünd'], ['street' => 'Friedrich-Wilhelm-Raiffeisen-Platz 1', 'zip' => '1020', 'city' => 'Wien']), 'Anderer Ort ungleich');
tvCheck(M::caseOnly(['street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz'], ['street' => 'HAUPTSTRASSE 1', 'zip' => '8010', 'city' => 'GRAZ']) === false
    && M::caseOnly(['street' => 'Hauptstraße 1', 'zip' => '8010', 'city' => 'Graz'], ['street' => 'HAUPTSTRAßE 1', 'zip' => '8010', 'city' => 'GRAZ']), 'Nur Groß-/Kleinschreibung');

// 2. Bestandskunde Agrana: WeConnect = VIES (Wien), TL Gmünd → Sitz bleibt, TL-Adresse Niederlassung + Rechnungsadresse.
$plan = C::plan([$address([])], [], $tenants);
$state = $wc(['customers' => [91 => $wien], 'by_uid' => ['ATU58198337' => [91]], 'vies' => ['ATU58198337' => $vies("Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien")]]);
$row = C::compare($plan, $state)[0];
$p = $row['payload'];
tvCheck($p['plan']['main_source'] === 'wc' && $p['plan']['tl_role'] === 'branch' && $p['plan']['tl_billing'] === true && !$p['plan']['wc_main_to_branch'], 'Agrana: Sitz bleibt '.json_encode($p['plan']));
tvCheck(!isset($p['differences']['street']) && !isset($p['differences']['city']), 'Agrana: keine Änderung der Hauptadresse');
$tlBranch = $extra($row, 'tl_main');
tvCheck($tlBranch !== null && $tlBranch['status'] === 'new' && $tlBranch['billing'] === true && $tlBranch['tl']['city'] === 'Gmünd', 'Agrana: Gmünd als neue Niederlassung + Rechnungsadresse');
tvCheck($row['category'] === 'vies' && $p['vies']['status'] === 'ok' && $p['vies']['score_wc'] === 100 && $p['vies']['score_tl'] < 92, 'Agrana: Kategorie VIES abweichend mit Werten '.json_encode($p['vies']));
// Gmünd existiert bereits als Niederlassung → keine neue Niederlassung.
$withBranch = $state; $withBranch['branches'][91] = [['id' => 5, 'name' => 'Agrana Gmünd', 'name_addition' => '', 'street' => 'Conrathstraße 7', 'zip' => '3950', 'city' => 'Gmünd', 'country_code' => 'AT']];
tvCheck($extra(C::compare($plan, $withBranch)[0], 'tl_main')['status'] === 'same', 'Vorhandene Niederlassung wird erkannt');

// 3. Bestandskunde mit veralteter Adresse: TL = VIES → VIES-Adresse wird Hauptadresse, bisherige wird Niederlassung.
$old = ['street' => 'Tragösser Straße 109', 'zip' => '8600', 'city' => 'Bruck an der Mur'] + $wien;
$state = $wc(['customers' => [91 => $old], 'by_uid' => ['ATU58198337' => [91]], 'vies' => ['ATU58198337' => $vies("CONRATHSTRAßE 7\nAT-3950 GMÜND")]]);
$row = C::compare($plan, $state)[0];
$p = $row['payload'];
tvCheck($p['plan']['main_source'] === 'vies' && $p['plan']['wc_main_to_branch'] && $p['plan']['tl_role'] === 'main', 'Veraltete Adresse: VIES zieht '.json_encode($p['plan']));
tvCheck($p['differences']['street'] === ['wc' => 'Tragösser Straße 109', 'tl' => 'CONRATHSTRAßE 7'] && $p['vies']['spelling'] === 'vies', 'Schreibweise VIES bei echter Abweichung (ss/ß) '.json_encode($p['differences']));
tvCheck(($extra($row, 'wc_main')['tl']['city'] ?? '') === 'Bruck an der Mur' && $extra($row, 'tl_main') === null && $row['category'] === 'vies', 'Bisherige Hauptadresse wird Niederlassung');
// Nur Groß-/Kleinschreibung → TL-Schreibweise.
$state['vies']['ATU58198337'] = $vies("CONRATHSTRASSE 7\nAT-3950 GMÜND");
$row = C::compare($plan, $state)[0];
tvCheck($row['payload']['vies']['spelling'] === 'tl' && $row['payload']['differences']['street']['tl'] === 'Conrathstrasse 7' && $row['payload']['differences']['city']['tl'] === 'Gmünd', 'Schreibweise TL bei reiner Groß-/Kleinschreibung');

// 4. Bestandskunde, VIES noch ausstehend: Regel 21 (anderer Ort → Sitz bleibt), UID wird eingereiht.
$state = $wc(['customers' => [91 => $wien], 'by_uid' => ['ATU58198337' => [91]]]);
$rows = C::compare($plan, $state);
tvCheck($rows[0]['payload']['vies']['status'] === 'pending' && $rows[0]['payload']['plan']['main_source'] === 'wc' && $rows[0]['category'] !== 'vies' && C::viesPendingUids($rows) === ['ATU58198337'], 'VIES ausstehend: Regel 21 und Einreihen');
// Gleicher Ort ohne VIES (DE) → Hauptadresse nach TL wie bisher.
$de = C::plan([$address(['uid' => 'DE115309545', 'country' => 'DE', 'street' => 'Hermann-Muth-Straße 4', 'zip' => '36039', 'city' => 'Fulda'])], [], $tenants);
$row = C::compare($de, $wc(['customers' => [7 => ['street' => 'Hermann-Muth-Str. 4', 'zip' => '36039', 'city' => 'FULDA', 'country_code' => 'DE', 'uid' => 'DE115309545'] + $wien], 'by_uid' => ['DE115309545' => [7]]]))[0];
tvCheck($row['payload']['vies']['status'] === 'none' && $row['payload']['plan']['main_source'] === 'tl' && $row['payload']['differences']['street']['tl'] === 'Hermann-Muth-Straße 4' && C::viesPendingUids([$row]) === [], 'DE: Hauptadresse nach TL, keine VIES-Abfrage');

// 5. Neues Unternehmen: TL ≠ VIES → VIES-Hauptadresse, TL-Adresse Niederlassung + Rechnungsadresse; TL = VIES → Hauptadresse TL.
$row = C::compare($plan, $wc(['vies' => ['ATU58198337' => $vies("Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien")]]))[0];
tvCheck($row['customer_id'] === null && $row['payload']['plan']['main_source'] === 'vies' && $row['payload']['plan']['tl_role'] === 'branch' && $row['payload']['plan']['tl_billing'] && $row['category'] === 'vies', 'Neu: VIES-Hauptadresse '.json_encode($row['payload']['plan']));
$row = C::compare($plan, $wc(['vies' => ['ATU58198337' => $vies("Conrathstrasse 7\nAT-3950 Gmünd")]]))[0];
tvCheck($row['payload']['plan']['main_source'] === 'tl' && $row['payload']['plan']['tl_role'] === 'main' && $row['category'] === 'new' && $row['payload']['vies']['spelling'] === 'tl', 'Neu: TL = VIES');
// FiBu-gesperrte TL-Adresse ≠ VIES → nur Niederlassung, keine Rechnungsadresse.
$row = C::compare(C::plan([$address(['fibu_locked' => 1])], [], $tenants), $wc(['vies' => ['ATU58198337' => $vies("Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien")]]))[0];
tvCheck($row['payload']['plan']['tl_role'] === 'branch' && $row['payload']['plan']['tl_billing'] === false, 'FiBu gesperrt: keine Rechnungsadresse');

// 6. Mehrere TL-Nummern derselben UID ohne VIES-Adresse (DE): FiBu-Adresse mit den meisten Rechnungen ist Hauptadresse.
$z = static fn(string $no, int $inv, int $locked = 0, string $city = 'Fulda'): array => $address(['tl_no' => $no, 'uid' => 'DE115309545', 'country' => 'DE', 'city' => $city, 'zip' => $no, 'invoices' => $inv, 'fibu_locked' => $locked]);
$rows = C::compare(C::plan([$z('253145', 85), $z('261003', 1, 0, 'Göttingen'), $z('261004', 200, 1, 'Eisenach')], [], $tenants), $wc());
$byNo = array_column($rows, null, 'tl_no');
tvCheck($byNo['253145']['payload']['plan']['tl_role'] === 'main' && $byNo['261003']['payload']['plan']['main_source'] === 'cluster' && $byNo['261003']['payload']['plan']['main_tl_no'] === '253145'
    && $byNo['261003']['payload']['plan']['tl_billing'] && !$byNo['261004']['payload']['plan']['tl_billing'], 'Cluster: FiBu-Adresse mit den meisten Rechnungen '.json_encode(array_map(static fn($r) => $r['payload']['plan'], $byNo)));
tvCheck($byNo['253145']['payload']['uid_group'] === ['261003', '261004'] && $byNo['261003']['payload']['uid_group'] === ['253145', '261004'], 'Cluster: gleiche UID wird angezeigt');
// Gleichstand → Abgleich offen (Prüffall).
$rows = C::compare(C::plan([$z('1', 5), $z('2', 5, 0, 'Kassel')], [], $tenants), $wc());
tvCheck($rows[0]['category'] === 'review' && str_contains(implode(' ', $rows[0]['payload']['reasons']), 'Abgleich offen') && $rows[1]['category'] === 'review', 'Cluster ohne eindeutige Hauptadresse ist Prüffall');
// Cluster mit VIES-Land, VIES ausstehend → vorläufig nach FiBu/Rechnungen.
$rows = C::compare(C::plan([$address(['tl_no' => '7', 'invoices' => 3]), $address(['tl_no' => '8', 'invoices' => 9, 'city' => 'Linz', 'zip' => '4020'])], [], $tenants), $wc());
$byNo = array_column($rows, null, 'tl_no');
tvCheck($byNo['8']['payload']['plan']['main_source'] === 'tl_provisional' && $byNo['7']['payload']['plan']['main_source'] === 'cluster', 'Cluster vorläufig bei ausstehender VIES-Prüfung');
// Cluster mit VIES: die TL-Adresse, die VIES entspricht, ist Hauptadresse; die andere Niederlassung.
$rows = C::compare(C::plan([$address(['tl_no' => '7', 'invoices' => 3]), $address(['tl_no' => '8', 'invoices' => 9, 'city' => 'Linz', 'zip' => '4020', 'street' => 'Hafenstraße 1'])], [], $tenants), $wc(['vies' => ['ATU58198337' => $vies("Conrathstraße 7\nAT-3950 Gmünd")]]));
$byNo = array_column($rows, null, 'tl_no');
tvCheck($byNo['7']['payload']['plan']['main_source'] === 'tl' && $byNo['8']['payload']['plan']['main_source'] === 'cluster' && $byNo['8']['payload']['plan']['main_tl_no'] === '7' && $byNo['8']['category'] === 'new', 'Cluster mit VIES-gleicher TL-Adresse');

// 7. VIES ungültig bzw. nicht zerlegbar.
$row = C::compare($plan, $wc(['vies' => ['ATU58198337' => $vies('', false)]]))[0];
tvCheck($row['payload']['vies']['status'] === 'invalid' && $row['payload']['plan']['main_source'] === 'tl' && C::viesPendingUids([$row]) === [], 'UID laut VIES ungültig');
$row = C::compare($plan, $wc(['vies' => ['ATU58198337' => $vies('irgendwo ohne PLZ')]]))[0];
tvCheck($row['payload']['vies']['status'] === 'unparsed' && $row['payload']['plan']['main_source'] === 'tl_provisional', 'Nicht zerlegbar: vorläufig TL');

// 8. Schwellwerte (wartbar, Nutzerauftrag 19.11.2026): Zonen gleich / Prüffall / verschieden.
$a1 = ['street' => 'Lamprechtshausener Str. 67', 'zip' => '5282', 'city' => 'Ranshofen'];
$a2 = ['street' => 'Lamprechtshausnerstr 67', 'zip' => '5282', 'city' => 'Ranshofen'];
$score = M::score($a1, $a2);
tvCheck(M::classify($a1, $a2, ['same' => $score, 'review' => 10]) === 'same' && M::classify($a1, $a2, ['same' => $score + 1, 'review' => $score]) === 'review'
    && M::classify($a1, $a2, ['same' => 100, 'review' => $score + 1]) === 'different', 'Zonen nach Schwellwerten ('.$score.' %)');
tvCheck(M::score(['street' => 'Hofer Straße 1', 'zip' => '4642', 'city' => 'Sattledt'], ['street' => 'Hofer Straße 6', 'zip' => '4642', 'city' => 'Sattledt']) === 100
    && M::classify(['street' => 'Hofer Straße 1', 'zip' => '4642', 'city' => 'Sattledt'], ['street' => 'Hofer Straße 6', 'zip' => '4642', 'city' => 'Sattledt']) === 'review', 'Andere Hausnummer nie gleich (Score übergeht einstellige Zahlen)');
tvCheck(M::classify(['street' => 'Gottfried-Schenker-Straße 1', 'zip' => '1120', 'city' => 'Wien'], ['street' => 'Gottfried-Schenker-Straße 1', 'zip' => '1110', 'city' => 'Wien']) === 'review', 'Gleiche Straße, andere PLZ ist Prüffall');
$row = C::compare(C::plan([$address(['street' => 'Lamprechtshausener Str. 67', 'zip' => '5282', 'city' => 'Ranshofen'])], [], $tenants),
    $wc(['vies' => ['ATU58198337' => $vies("Lamprechtshausnerstr 67\nAT-5282 Ranshofen")], 'vies_thresholds' => ['same' => 100, 'review' => 50]]))[0];
tvCheck($row['category'] === 'review' && str_contains(implode(' ', $row['payload']['reasons']), 'Prüfbereich'), 'Prüfbereich wird Prüffall');
$row = C::compare(C::plan([$address(['street' => 'Lamprechtshausener Str. 67', 'zip' => '5282', 'city' => 'Ranshofen'])], [], $tenants),
    $wc(['vies' => ['ATU58198337' => $vies("Lamprechtshausnerstr 67\nAT-5282 Ranshofen")], 'vies_thresholds' => ['same' => 50, 'review' => 40]]))[0];
tvCheck($row['category'] === 'new' && $row['payload']['plan']['tl_role'] === 'main', 'Niedrige Schwelle: gleich');

// 9. Rechnungsadresse auch an der Hauptadresse, wenn sie die FiBu-freigegebene TL-Adresse ist (Nutzer 19.11.2026).
$row = C::compare($plan, $wc(['vies' => ['ATU58198337' => $vies("Conrathstrasse 7\nAT-3950 Gmünd")]]))[0];
tvCheck($row['payload']['plan']['main_billing'] === true, 'Hauptadresse + Rechnungsadresse');
$row = C::compare(C::plan([$address(['fibu_locked' => 1])], [], $tenants), $wc(['vies' => ['ATU58198337' => $vies("Conrathstrasse 7\nAT-3950 Gmünd")]]))[0];
tvCheck($row['payload']['plan']['main_billing'] === false, 'FiBu gesperrt: keine Rechnungsadresse an der Hauptadresse');
$row = C::compare($plan, $wc(['customers' => [91 => $wien], 'by_uid' => ['ATU58198337' => [91]], 'vies' => ['ATU58198337' => $vies("Friedrich-Wilhelm-Raiffeisen-Platz 1\nAT-1020 Wien")]]))[0];
tvCheck($row['payload']['plan']['main_billing'] === false && $row['payload']['plan']['tl_billing'] === true, 'Sitz bleibt: Rechnungsadresse nur an der TL-Niederlassung');

// Akzent-Unterschiede sind keine Abweichung (Nutzer 19.11.2026), Fall TL-Nr. 260747 (Aluflexpack, HR).
$tlHr = ['street' => 'ULICA DR. FRANJE TUDMANA 25', 'zip' => '23241', 'city' => 'Policnik'];
$viesHr = ['street' => 'ULICA DR. FRANJE TUĐMANA 25', 'zip' => '23241', 'city' => 'Poličnik'];
tvCheck(M::keysEqual('TUDMANA', 'TUĐMANA') && M::keysEqual('Policnik', 'Poličnik') && M::keysEqual('Škoda', 'Skoda') && M::keysEqual('Łódź', 'Lodz'), 'Akzente gleich');
tvCheck(M::keysEqual('München', 'Muenchen') && M::keysEqual('München', 'Munchen') && M::keysEqual('Müllerstraße 1', 'Muellerstr. 1') && !M::keysEqual('Hauptstraße 1', 'Hauptstraße 2'), 'Umlaute in beiden Schreibweisen, Hausnummern weiter verschieden');
tvCheck(M::score($tlHr, $viesHr) === 100 && M::classify($tlHr, $viesHr) === 'same' && M::samePlace(['city' => 'Munchen'], ['city' => 'München']), 'Akzentfreie Ähnlichkeit, Einstufung gleich');
tvCheck(M::classify(['street' => 'ULICA DR. FRANJE TUDMANA 27'] + $tlHr, $viesHr) !== 'same', 'Andere Hausnummer trotz Akzentgleichheit nicht gleich');
$foldWithoutIntl = new ReflectionMethod(M::class, 'foldWithoutIntl');
foreach (['Poličnik Tuđmana', 'Škoda Žilina', 'Łódź Ærø', 'Ñandú São Paulo', 'Ştefan Ţară Șură Țăndărei', 'İstanbul Çorlu', 'Ölbad Ämter Übel'] as $sample) {
    tvCheck(M::fold($sample) === $foldWithoutIntl->invoke(null, strtr($sample, ['đ' => 'd', 'Đ' => 'D', 'ł' => 'l', 'Ł' => 'L', 'ø' => 'o', 'Æ' => 'AE'])), 'Ersatz ohne intl wie Normalizer: '.$sample.' → '.M::fold($sample).' / '.$foldWithoutIntl->invoke(null, $sample));
}

echo "Translogica-Abgleich mit VIES (inkl. Akzent-Regel): Länder, Zerlegung, Gleichheit, Schreibweise, Bestandskunden (Sitz bleibt / VIES zieht), neue Unternehmen, UID-Gruppen, ausstehend/ungültig, Schwellwerte und Rechnungsadresse an der Hauptadresse geprüft.\n";
