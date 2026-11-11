<?php
declare(strict_types=1);

/*
 * Regel-Erkennung des Frachtmatriximports (Nutzerentscheidungen 10.11.2026, _manual/frachtmatrix-regel-erkennung.md).
 * Grundlage: 10 echte Frachtführer-Tabellen des Nutzers, anonymisiert (Beträge verfälscht, Aufbau,
 * Regionen und PLZ unverändert) unter tests/fixtures/frachtmatrix_regel/.
 *
 * Nutzerbefund: 01 eindeutig, Zonen links→rechts ergänzen; 02 wie 01; 04 transponieren, Zonen ergänzen;
 * 06 Einheit aus dem Formular; 09 bereitet der Benutzer vor (Meldung). 02: nur die Zeile zum Lademittel.
 * 03, 05, 07, 08, 10 erkennen die bestehenden Parser; dort bleibt das Ergebnis unverändert.
 *
 * Aufruf: php tests/freight_matrix_rule_recognizer_test.php
 */

use App\Services\FreightMatrixImportSelection;
use App\Services\FreightMatrixRuleRecognizer as Rules;

require dirname(__DIR__).'/app/bootstrap.php';

$dir = __DIR__.'/fixtures/frachtmatrix_regel';
$fixture = static fn(string|int $name): string => (string)file_get_contents($dir.'/'.str_pad((string)$name, 2, '0', STR_PAD_LEFT).'.tsv');
$eup = ['code'=>'EUR_120X80', 'name'=>'Europalette', 'short_label'=>'EUP'];
$ibc = ['code'=>'IBC', 'name'=>'IBC Container', 'short_label'=>''];
$pal = ['code'=>'PAL', 'name'=>'Palette', 'short_label'=>'Pal.'];
$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void { if (!$ok) { $failures[] = $message; } };
$labels = static fn(array $r): array => array_column($r['result']['rows'] ?? [], 'label');

// Bestand: Wo ein bestehender Parser greift, wird die Regel-Erkennung nicht verwendet.
foreach (['03'=>'FP', '05'=>'FP', '07'=>'FP', '08'=>'FP', '10'=>'FP'] as $name => $basis) {
    $check(!empty(FreightMatrixImportSelection::validate($fixture($name), $basis)['ok']), "$name: bestehender Parser erkennt die Tabelle nicht mehr");
}
foreach (['01', '02', '04', '06', '09'] as $name) {
    foreach (['FP', 'VP', 'PP', 'GW'] as $basis) {
        $check(empty(FreightMatrixImportSelection::validate($fixture($name), $basis)['ok']), "$name/$basis: bestehender Parser erkennt die Tabelle – Regel-Erkennung wäre nicht nötig");
    }
}

// 01: PLZ-Listen im Spaltenkopf (mehrzeilige Zellen), keine Zonennummern → Zone 1–6 (R1, R2), Eckfeld/Fußzeile ignoriert (R5).
$r = Rules::recognize($fixture('01'), 'FP', '', $eup);
$check($r['ok'] && $r['zone_kind'] === 'postal' && !$r['transposed'], '01: nicht als PLZ-Tabelle erkannt: '.implode(' ', $r['errors']));
$check(($r['result']['zone_numbers'] ?? []) === [1, 2, 3, 4, 5, 6], '01: Zonen 1–6 erwartet');
$check(count($r['result']['rows'] ?? []) === 20 && ($r['result']['rows'][0]['label'] ?? '') === '1 Lademittel' && ($r['result']['rows'][19]['pallet_count'] ?? 0) === 20, '01: 20 Mengenzeilen erwartet');
$check(($r['result']['metadata']['plz_rows'][0] ?? []) === ['80-86', '10-14', '30-37', '20-22', '60-64', '65-69'] && ($r['result']['metadata']['plz_rows'][4][1] ?? '') === '90-95', '01: PLZ-Zeilen falsch: '.json_encode($r['result']['metadata']['plz_rows'] ?? null));
$check(($r['result']['rows'][0]['prices'][1] ?? null) === 28.19 && ($r['result']['rows'][19]['prices'][6] ?? null) === 610.35, '01: Preise falsch: '.json_encode([$r['result']['rows'][0]['prices'] ?? null]));
$check((bool)array_filter($r['notes'], static fn(string $n): bool => str_contains($n, 'A22')) && (bool)array_filter($r['notes'], static fn(string $n): bool => str_contains($n, '(A1)')), '01: Fußzeile/Eckfeld nicht als „nicht importiert“ genannt');
$text01 = Rules::recognize($fixture('01'), 'FP', 'text', $eup);
$check($text01['ok'] && ($text01['result']['metadata']['zone_labels'][2] ?? '') === '10-14, 23-28, 70-73, 87-89, 90-95', '01 Freitext: Zonenbezeichnung falsch');

// 02: Regionen als Zonen (Freitext über zwei Kopfzeilen), Zeilen je Lademittel → nur die passende Zeile.
$r = Rules::recognize($fixture('02'), 'FP', '', $eup);
$check($r['ok'] && $r['zone_kind'] === 'text', '02/EUP: nicht erkannt: '.implode(' ', $r['errors']));
$check(($r['result']['metadata']['zone_labels'] ?? []) === [1=>'Steiermark, südliches Burgenland', 2=>'Wien / Nö', 3=>'OÖ', 4=>'Kärnten', 5=>'Salzburg', 6=>'Tirol', 7=>'Vorarlberg, Osttirol'], '02: Zonenbezeichnungen falsch: '.json_encode($r['result']['metadata']['zone_labels'] ?? null, JSON_UNESCAPED_UNICODE));
$check($labels($r) === ['1 Lademittel'] && ($r['result']['rows'][0]['prices'][1] ?? null) === 44.49, '02/EUP: Zeile „Euro Pal“ erwartet');
$check((bool)array_filter($r['notes'], static fn(string $n): bool => str_contains($n, '„Container“')), '02/EUP: Hinweis auf nicht importierte Zeile fehlt');
$r = Rules::recognize($fixture('02'), 'FP', '', $ibc);
$check($r['ok'] && ($r['result']['rows'][0]['prices'][1] ?? null) === 57.49, '02/IBC: Zeile „Container“ erwartet');
$r = Rules::recognize($fixture('02'), 'FP', '', $pal);
$check(!$r['ok'] && $r['applicable'] && str_contains($r['errors'][0] ?? '', 'Keine Zeile passt zum gewählten Lademittel „Palette“'), '02/PAL: Meldung „keine passende Zeile“ erwartet: '.json_encode($r['errors']));

// 04: Ziele in Zeilen, Staffeln im zweizeiligen Kopf „bis 3 IBC (je / IBC)“ → gedreht (R3), Zonen 1–5 (R1).
$r = Rules::recognize($fixture('04'), 'FP', '', $ibc);
$check($r['ok'] && $r['transposed'] && $r['zone_kind'] === 'text', '04: nicht gedreht erkannt: '.implode(' ', $r['errors']));
$check($labels($r) === ['1 IBC', 'bis 3 IBC', 'bis 5 IBC', 'ab 6 IBC'], '04: Staffeln falsch: '.json_encode($labels($r)));
$check(($r['result']['metadata']['zone_labels'] ?? []) === [1=>'Untersteiermark', 2=>'Obersteiermark', 3=>'Oberösterreich', 4=>'Wien, Niederösterreich', 5=>'Rest Österreich'], '04: Zonen falsch');
$check(($r['result']['rows'][1]['prices'][2] ?? null) === 55.71, '04: Preis „bis 3 IBC“ Obersteiermark falsch: '.json_encode($r['result']['rows'][1]['prices'] ?? null));
$r = Rules::recognize($fixture('04'), 'FP', 'postal', $ibc);
$check(!$r['ok'] && str_contains($r['errors'][0] ?? '', 'Zelle A3'), '04/PLZ: Fehler mit Quellzelle A3 erwartet: '.json_encode($r['errors'], JSON_UNESCAPED_UNICODE));

// 06: Gewichte ohne Einheit (R4, Gewichtsmatrix), PLZ im Kopf, Sammelüberschrift „PLZ“ ignoriert (R5).
$r = Rules::recognize($fixture('06'), 'GW', '', $pal);
$check($r['ok'] && ($r['result']['schema'] ?? '') === 'freight_weight_text_zones', '06/GW: nicht erkannt: '.implode(' ', $r['errors']));
$check(count($r['result']['rows'] ?? []) === 31 && ($r['result']['rows'][0]['label'] ?? '') === 'bis 50 kg' && ($r['result']['rows'][30]['weight_to_kg'] ?? null) === 4000.0, '06/GW: Gewichtsstaffeln falsch');
$check(($r['result']['metadata']['zone_labels'][1] ?? '') === '8061-8795' && count($r['result']['zone_numbers'] ?? []) === 6, '06/GW: Zonen falsch');
// Quelle enthält „70-75- 88-94“: mit Zonenangabe PLZ eine Meldung mit Zelle statt stiller Umdeutung.
$r = Rules::recognize($fixture('06'), 'GW', 'postal', $pal);
$check(!$r['ok'] && ($r['errors'] ?? []) === ['Zone 2, Zelle C2: „10-28, 70-75- 88-94“ ist keine eindeutige PLZ.'], '06/PLZ: Meldung zur Zelle C2 erwartet: '.json_encode($r['errors'], JSON_UNESCAPED_UNICODE));

// 09: Paket-Ländermatrix mit Land und Code → Meldung zur Vorbereitung (R6), kein Ergebnis.
$r = Rules::recognize($fixture('09'), 'PP', '', ['code'=>'PAKET', 'name'=>'Paket', 'short_label'=>'PK']);
$check(!$r['ok'] && $r['applicable'] && str_contains($r['errors'][0] ?? '', 'Bitte die Tabelle vorbereiten'), '09: Vorbereitungsmeldung erwartet: '.json_encode($r['errors'], JSON_UNESCAPED_UNICODE));

// Gleiche Bedeutung wie der bestehende Parser, wo beide greifen (Prüfung der Regeln, nicht des Einsatzwegs).
foreach (['03'=>$pal, '05'=>$eup, '07'=>$pal] as $name => $unit) {
    $old = FreightMatrixImportSelection::validate($fixture($name), 'FP');
    $new = Rules::recognize($fixture($name), 'FP', '', $unit);
    $project = static fn(array $result): array => array_map(static fn(array $row): array => [$row['pallet_count'], array_map(static fn($p) => $p === null ? null : round((float)$p, 2), $row['prices'])], $result['rows'] ?? []);
    $check($new['ok'] && $project($old) === $project($new['result']) && $old['zone_numbers'] === $new['result']['zone_numbers'], "$name: Regel-Erkennung weicht vom bestehenden Parser ab");
}

// Unklare Eingaben: ohne Preise nicht zuständig, mehrere Preisbereiche → Meldung.
$r = Rules::recognize("Land\tZone 1\nAT\tWien", 'FP', '', $pal);
$check(!$r['ok'] && !$r['applicable'], 'Ohne Preise darf die Regel-Erkennung nicht zuständig sein');
$r = Rules::recognize("\tZone 1\tZone 2\n1 Pal.\t10,00\t11,00\n2 Pal.\t12,00\t13,00\n\nPaket\n1 Pal.\t1,00\t2,00\n2 Pal.\t3,00\t4,00", 'FP', '', $pal);
$check(!$r['ok'] && str_contains($r['errors'][0] ?? '', 'mehrere Preisbereiche'), 'Mehrere Preisbereiche: Meldung erwartet');

// Lademittelzuordnung
$check(Rules::matchesLoadUnit('Euro Pal', $eup) && Rules::matchesLoadUnit('EUP', $eup) && Rules::matchesLoadUnit('Container', $ibc) && !Rules::matchesLoadUnit('Container', $eup) && !Rules::matchesLoadUnit('Euro Pal', $ibc), 'Lademittelzuordnung falsch');

if ($failures) { fwrite(STDERR, "FEHLER\n".implode("\n", $failures)."\n"); exit(1); }
echo "OK: Regel-Erkennung an 10 anonymisierten Frachtführer-Tabellen (01, 02, 04, 06 erkannt; 09 Meldung; 03/05/07/08/10 Bestand)\n";
