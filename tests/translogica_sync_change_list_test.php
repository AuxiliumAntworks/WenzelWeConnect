<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

// Geplante Änderungen im Testlauf nach Aktion gruppiert (Nutzerauftrag 19.11.2026): Wird angelegt / geändert / ergänzt,
// Ansprechpartner, Niederlassungen (inkl. „wird Hauptadresse“ und bisherige Hauptadresse).
use App\Views\TranslogicaSyncChangeList as L;

function tclCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$country = static fn(string $code): string => $code === 'AT' ? 'Österreich' : $code;

// Bestehendes Unternehmen: Ändern vs. Ergänzen, Ansprechpartner, Niederlassungen.
$g = L::groups([
    'wc_customer' => ['id' => 1],
    'main' => ['street' => 'Kärntner Straße 6', 'zip' => '8770', 'city' => 'St. Michael', 'country' => 'AT'],
    'differences' => ['street' => ['wc' => 'Tragösser Straße 109', 'tl' => 'Kärntner Straße 6'], 'payment_days' => ['wc' => '', 'tl' => '30'], 'match_code' => ['wc' => '', 'tl' => 'CF']],
    'missing_contacts' => [['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => 'a@example.test'], ['first_name' => '', 'last_name' => '', 'email' => 'buchhaltung@example.test']],
    'contact_updates' => 2,
    'plan' => ['promote_branch_name' => 'CF – St. Michael, 8770 St. Michael'],
    'branches' => [
        ['status' => 'same', 'tl' => ['name1' => 'X', 'street' => 'A 1', 'zip' => '1', 'city' => 'B', 'country' => 'AT'], 'differences' => []],
        ['status' => 'new', 'wc_main' => true, 'tl' => ['name1' => 'CF', 'street' => 'Tragösser Straße 109', 'zip' => '8600', 'city' => 'Bruck an der Mur', 'country' => 'AT'], 'differences' => []],
        ['status' => 'change', 'tl' => ['name1' => 'CF', 'street' => 'Weg 2', 'zip' => '8605', 'city' => 'Kapfenberg', 'country' => 'AT'], 'differences' => ['street' => ['wc' => 'Weg 1', 'tl' => 'Weg 2']]],
    ],
], '209367', $country);
tclCheck($g['create'] === null, 'Bestand: nicht „Wird angelegt“');
tclCheck($g['changed'] === [['label' => 'Straße', 'old' => 'Tragösser Straße 109', 'new' => 'Kärntner Straße 6']], 'Wird geändert '.json_encode($g['changed']));
tclCheck(array_column($g['added'], 'label') === ['Zahlungsziel (Tage netto)', 'Match-Code'], 'Wird ergänzt '.json_encode($g['added']));
tclCheck($g['contacts'] === ['neu: Anna Muster · a@example.test', 'neu: Funktionspostfach · buchhaltung@example.test', '2 vorhandene werden ergänzt (Details in der Detailzeile)'], 'Ansprechpartner '.json_encode($g['contacts']));
tclCheck(count($g['branches']) === 3 && $g['branches'][0] === 'wird Hauptadresse: CF – St. Michael, 8770 St. Michael'
    && $g['branches'][1] === 'neu (bisherige Hauptadresse): CF, Tragösser Straße 109, 8600 Bruck an der Mur, Österreich'
    && str_contains($g['branches'][2], 'ändern: CF, Weg 2') && str_contains($g['branches'][2], 'Straße: Weg 1 → Weg 2'), 'Niederlassungen '.json_encode($g['branches']));

// Neues Unternehmen: Wird angelegt + Ergänzungen aus TL.
$n = L::groups([
    'name' => 'Neukunde GmbH', 'uid' => 'ATU1', 'main' => ['street' => 'Lagerweg 5', 'zip' => '8010', 'city' => 'Graz', 'country' => 'AT'],
    'payment' => ['days' => 15, 'review' => ''], 'differences' => [], 'branches' => [],
    'details' => ['tl' => [['role' => 'main', 'match_code' => 'NEUKUNDE']]],
], '209998', $country);
tclCheck($n['create'] === ['name' => 'Neukunde GmbH', 'address' => 'Lagerweg 5, 8010 Graz, Österreich'], 'Wird angelegt '.json_encode($n['create']));
tclCheck(array_column($n['added'], 'new') === ['209998', 'ATU1', 'NEUKUNDE', '15'], 'Neu: Ergänzungen '.json_encode($n['added']));
// Zahlungsbedingung im Prüfbereich wird bei neuen Unternehmen nicht als Ergänzung gezeigt.
$r = L::groups(['name' => 'X', 'uid' => '', 'main' => ['street' => 'A', 'zip' => '1', 'city' => 'B', 'country' => 'AT'], 'payment' => ['days' => 30, 'review' => 'Monatsende'], 'details' => ['tl' => []]], '1', $country);
tclCheck(array_column($r['added'], 'label') === ['TL-Nummer'], 'Prüfbereich Zahlung nicht ergänzt '.json_encode($r['added']));

echo "Translogica-Testlauf: Änderungen nach Aktion gruppiert (angelegt, geändert, ergänzt, Ansprechpartner, Niederlassungen) passed\n";
