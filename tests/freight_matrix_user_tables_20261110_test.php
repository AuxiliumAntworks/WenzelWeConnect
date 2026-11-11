<?php
declare(strict_types=1);

/*
 * Nutzerentscheidungen 10.11.2026 (Frachtmatrix-Import, Beispieltabellen des Nutzers):
 * - Zeilenbezeichnungen gibt es nur als „x Lademittel“, „bis x Lademittel“ und „ab x Lademittel“.
 *   „x Lademittel“ ist auch in Staffeltabellen für jede Menge zulässig (genau diese Menge),
 *   in „Matrix importieren“ und im KI-Weg. Nichts wird umgeschrieben.
 * - Die Preisbedeutung kommt aus der Preisbasis im Formular: Preise bleiben unverändert.
 * - Mehrzeilige Zonentexte werden einheitlich mit „, “ verbunden.
 * - „10..-12..“ ist der PLZ-Bereich 10–12; Punkt-Schreibweise ist PLZ (beide Importwege).
 * - Zeilenumbruch in einer Zelle wird wie eine eigene Zeile mit „, “ verbunden.
 * Ohne Datenbank; die Lademittelzuordnung aus dem Formular prüft
 * tests/freight_matrix_ibc_tiers_storage_test.php (MariaDB).
 */

require dirname(__DIR__).'/app/bootstrap.php';

use App\Services\FreightMatrixAiGrid;
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixLayoutImport;
use App\Services\FreightMatrixShipmentTierService as Tier;
use App\Services\FreightMatrixZoneText;
use App\Services\ZoneModelService;

$failures = [];
$checks = 0;
$check = static function (bool $ok, string $message) use (&$failures, &$checks): void { $checks++; if (!$ok) { $failures[] = $message; } };

$fixture = static fn(string $name): string => (string)file_get_contents(__DIR__.'/fixtures/'.$name);
$labels = ['1 FP','2 FP','3 FP','4 FP','5 FP','6 FP','7 FP','8 FP','9 FP','10 FP','bis 15 FP','bis 20 FP','bis 25 FP','bis 34 FP'];
$counts = [1,2,3,4,5,6,7,8,9,10,15,20,25,34];
$zones = [1=>'80..',2=>'Steiermark, Süd-Burgenland',3=>'Wien, NÖ, Nord-Burgenland',4=>'OÖ',5=>'Kärnten',6=>'Salzburg',7=>'Vorarlberg',8=>'Tirol'];

// 1) Mengenstaffel „1 FP … 10 FP, bis 15 FP … bis 34 FP“ mit Palettenpreisen und Sendungspreisen.
$input = $fixture('freight_matrix_user_fp_tiers_20261110.tsv');
foreach (['FP', 'VP'] as $basis) {
    $r = Selection::validate($input, $basis);
    $check(!empty($r['ok']), $basis.': nicht importfähig: '.implode('; ', $r['errors'] ?? []));
    if (empty($r['ok'])) { continue; }
    $check(array_column($r['rows'], 'label') === $labels, $basis.': Zeilenbezeichnungen umgeschrieben.');
    $check(array_column($r['rows'], 'pallet_count') === $counts, $basis.': Mengen falsch.');
    $check($r['metadata']['zone_labels'] === $zones, $basis.': Zonentexte nicht mit „, “ verbunden.');
    // Preise unverändert, auch bei Sendungspreisen keine Multiplikation mit der Menge.
    $check($r['rows'][1]['prices'][1] === 46.8 && $r['rows'][9]['prices'][7] === 415.31 && $r['rows'][13]['prices'][8] === 1022.78, $basis.': Preise verändert.');
    foreach ($r['rows'] as $i => $row) {
        $exact = $i >= 1 && $i <= 9;
        $check(($row['tier_prefix'] ?? null) === ($i >= 10 ? 'bis' : ''), $basis.': Präfix in Zeile '.($i + 1).'.');
        if ($exact) { $check($row['info'] === '', $basis.': „x Lademittel“ mit erfundenem Info-Text: '.$row['info']); }
    }
    $check($r['rows'][0]['info'] === ($basis === 'FP' ? 'Preis je Lademittel' : 'Sendungspreis für ein Lademittel'), $basis.': „1 FP“ verändert.');
    $check($r['rows'][10]['info'] === ($basis === 'FP' ? 'Preis je Lademittel bis zur angegebenen Menge' : 'Pauschalpreis bis zur angegebenen Menge'), $basis.': „bis“-Zeile verändert.');
    $check(Selection::validate($r['raw'], $basis) === $r, $basis.': Wiederholung weicht ab.');
}
// Weiterhin unzulässig: absteigende Mengen, doppelte Mengen, „ab“ nicht am Ende, falsche Preisbasis.
foreach ([
    'absteigend' => str_replace("3 FP\t", "1 FP\t", $input),
    'doppelt' => str_replace("bis 15 FP\t", "10 FP\t", $input),
    'ab vor bis' => str_replace("bis 15 FP\t", "ab 15 FP\t", $input),
] as $name => $invalid) {
    $check(empty(Selection::validate($invalid, 'FP')['ok']), 'Unzulässig angenommen: '.$name);
}
foreach (['PP', 'GW'] as $basis) { $check(empty(Selection::validate($input, $basis)['ok']), 'Falsche Preisbasis angenommen: '.$basis); }
// Gespeicherte Bezeichnungen behalten ihre Bedeutung (keine Neuinterpretation bestehender Angebotszeilen).
$check(Tier::definition('3 Pal.') === null && !Tier::isBound('3 Pal.') && Tier::isBound('bis 3 Pal.'), 'Bedeutung gespeicherter Bezeichnungen verändert.');

// 2) KI-Weg (gemeinsame Prüfung): dieselbe Tabelle mit Zellverweisen liefert dieselben Zeilen.
$grid = new FreightMatrixAiGrid($input);
$layout = ['zones'=>[], 'rows'=>[], 'prices'=>[], 'ignored'=>[]];
for ($c = 2; $c <= 9; $c++) {
    $layout['zones'][] = ['header'=>'R1C'.$c, 'cells'=>array_values(array_filter(['R2C'.$c, 'R3C'.$c], static fn(string $id): bool => trim((string)($grid->cells[(int)substr($id, 1, 1)][$c] ?? '')) !== ''))];
}
for ($r = 4; $r <= 17; $r++) {
    $layout['rows'][] = ['label'=>['R'.$r.'C1'], 'hint'=>null];
    $layout['prices'][] = array_map(static fn(int $c): string => 'R'.$r.'C'.$c, range(2, 9));
}
foreach (['FP', 'VP'] as $basis) {
    $ki = (new FreightMatrixLayoutImport($grid))->validate($layout, $basis, 'text');
    $direct = Selection::validate($input, $basis);
    $check(!empty($ki['ok']), 'KI '.$basis.': '.implode('; ', $ki['errors'] ?? []));
    if (empty($ki['ok'])) { continue; }
    $project = static fn(array $rows): array => array_map(static fn(array $row): array => [$row['label'], $row['pallet_count'], $row['info'], $row['prices'], $row['tier_prefix'] ?? null], $rows);
    $check($project($ki['rows']) === $project($direct['rows']), 'KI '.$basis.': Zeilen weichen vom direkten Import ab.');
    $check($ki['metadata']['zone_labels'] === $zones, 'KI '.$basis.': Zonentexte.');
}

// 3) Gewichtsstaffel mit zweizeiligen Textzonen: einheitlich „, “ für beide Preisbasen.
$weight = $fixture('freight_matrix_user_kg_text_20261110.tsv');
foreach (['GW', 'PP'] as $basis) {
    $r = Selection::validate($weight, $basis);
    $check(!empty($r['ok']) && ($r['metadata']['zone_labels'] ?? null) === $zones, $basis.': Gewichtsstaffel/Zonentexte: '.implode('; ', $r['errors'] ?? []));
    $check(array_column($r['rows'] ?? [], 'weight_to_kg') === [50.0, 100.0, 150.0] && ($r['rows'][2]['prices'][8] ?? null) === 39.68, $basis.': Gewichte/Preise.');
}
foreach (['FP', 'VP'] as $basis) { $check(empty(Selection::validate($weight, $basis)['ok']), 'Gewichtsstaffel mit '.$basis.' angenommen.'); }

// 4) PLZ: „10..-12..“ ist ein Bereich; bestehende Schreibweisen unverändert.
$plz = static fn(string $text): array => array_map(static fn(array $r): string => $r['from'].'-'.$r['to'], ZoneModelService::parsePostalCodeCell($text));
foreach ([
    '10..-12..' => ['10-12'], '40..-49..' => ['40-49'], '10.. - 12..' => ['10-12'], '10..,12..' => ['10-10', '12-12'],
    '80..' => ['80-80'], '80' => ['80-80'], '80xx' => ['8000-8099'], '8000-8999' => ['8000-8999'], '1010 - 1230' => ['1010-1230'],
    'A-80..' => ['80-80'], 'PLZ 4020-4030' => ['4020-4030'], 'Steiermark' => [],
] as $text => $expected) {
    $check($plz((string)$text) === $expected, 'PLZ „'.$text.'“: '.json_encode($plz((string)$text)));
}

// 5) Nutzerentscheidung 10.11.2026: Punkt-Schreibweise ist PLZ – in „Matrix importieren“ und im KI-Weg.
$ranges = static function (array $validation): array {
    $payload = ZoneModelService::payloadFromValidation(['country_code'=>'AT'] + $validation, 'Synthetic origin');
    $out = [];
    foreach ($payload['zones'] ?? [] as $zone) { $out[$zone['number']] = array_map(static fn(array $r): string => $r['from'].'-'.$r['to'], $zone['ranges']); }
    return $out;
};
$dotted = "\tZone 1\tZone 2\tZone 3\n\t10..-12..\t80..\t\"40..-45..\n46..-49..\"\n1 FP\t€ 10,00\t€ 20,00\t€ 30,00\n2 FP\t€ 18,00\t€ 36,00\t€ 54,00\nbis 5 FP\t€ 40,00\t€ 80,00\t€ 99,00\n";
// Angrenzende Bereiche („40..-45..“, „46..-49..“) fasst die bestehende Normalisierung zusammen.
$expectedRanges = [1=>['10-12'], 2=>['80-80'], 3=>['40-49']];
foreach (['FP', 'VP'] as $basis) {
    $r = Selection::validate($dotted, $basis);
    $check(!empty($r['ok']) && ($r['schema'] ?? '') === 'pallet_tier_postal_zones', 'Punkt-PLZ '.$basis.' nicht als PLZ erkannt: '.implode('; ', $r['errors'] ?? []).' '.($r['schema'] ?? ''));
    if (!empty($r['ok'])) { $check($ranges($r) === $expectedRanges, 'Punkt-PLZ '.$basis.': Bereiche '.json_encode($ranges($r))); }
}
$dottedGrid = new FreightMatrixAiGrid($dotted);
$dottedLayout = ['zones'=>[['header'=>'R1C2','cells'=>['R2C2']], ['header'=>'R1C3','cells'=>['R2C3']], ['header'=>'R1C4','cells'=>['R2C4']]],
    'rows'=>[['label'=>['R3C1'],'hint'=>null], ['label'=>['R4C1'],'hint'=>null], ['label'=>['R5C1'],'hint'=>null]],
    'prices'=>[['R3C2','R3C3','R3C4'], ['R4C2','R4C3','R4C4'], ['R5C2','R5C3','R5C4']], 'ignored'=>[]];
$ki = (new FreightMatrixLayoutImport($dottedGrid))->validate($dottedLayout, 'FP', 'postal');
$check(!empty($ki['ok']), 'KI Punkt-PLZ abgewiesen: '.implode('; ', $ki['errors'] ?? []));
if (!empty($ki['ok'])) { $check($ranges($ki) === $expectedRanges, 'KI Punkt-PLZ: Bereiche '.json_encode($ranges($ki))); }
// Absteigende Punkt-Bereiche werden weiter abgewiesen.
$check(empty((new FreightMatrixLayoutImport(new FreightMatrixAiGrid(str_replace('10..-12..', '12..-10..', $dotted))))->validate($dottedLayout, 'FP', 'postal')['ok']), 'Absteigender Punkt-Bereich angenommen.');
// Gewichtsstaffel mit Punkt-PLZ.
$weightDotted = "\tZone 1\tZone 2\n\t10..-12..\t80..\nbis 50 kg\t€ 12,23\t€ 14,45\nbis 100 kg\t€ 14,45\t€ 17,78\n";
$r = Selection::validate($weightDotted, 'GW');
$check(!empty($r['ok']) && $ranges($r) === [1=>['10-12'], 2=>['80-80']], 'Gewichtsstaffel Punkt-PLZ: '.implode('; ', $r['errors'] ?? []).' '.json_encode($ranges($r)));
// Gemischte Zeile (PLZ und Text) bleibt Freitext (keine Option „PLZ, sonst Freitext je Zone“).
$mixed = Selection::validate($input, 'FP');
$check(($mixed['schema'] ?? '') === 'pallet_tier_text_zones' && ($mixed['metadata']['zone_labels'][1] ?? '') === '80..', 'Gemischte Zeile nicht Freitext.');

// 6) Nutzerentscheidung 10.11.2026: Zeilenumbruch in einer Zelle wird wie eine eigene Zeile mit „, “ verbunden.
$inCell = explode("\n", rtrim($input, "\n"));
$inCell[1] = "\t80..\t\"Steiermark\nSüd-Burgenland\"\t\"Wien, NÖ\nNord-Burgenland\"\tOÖ\tKärnten\tSalzburg\tVorarlberg\tTirol";
unset($inCell[2]);
$inCell = implode("\n", $inCell)."\n";
foreach (['FP', 'VP'] as $basis) {
    $r = Selection::validate($inCell, $basis);
    $check(!empty($r['ok']) && ($r['metadata']['zone_labels'] ?? null) === $zones, 'Umbruch in Zelle '.$basis.': '.json_encode($r['metadata']['zone_labels'] ?? $r['errors'], JSON_UNESCAPED_UNICODE));
}
$inCellGrid = new FreightMatrixAiGrid($inCell);
$inCellLayout = $layout;
foreach ($inCellLayout['zones'] as $i => $zone) { $inCellLayout['zones'][$i]['cells'] = ['R2C'.($i + 2)]; }
foreach ($inCellLayout['rows'] as $i => $row) { $inCellLayout['rows'][$i]['label'] = ['R'.($i + 3).'C1']; $inCellLayout['prices'][$i] = array_map(static fn(int $c): string => 'R'.($i + 3).'C'.$c, range(2, 9)); }
$ki = (new FreightMatrixLayoutImport($inCellGrid))->validate($inCellLayout, 'FP', 'text');
$check(!empty($ki['ok']) && ($ki['metadata']['zone_labels'] ?? null) === $zones, 'KI Umbruch in Zelle: '.json_encode($ki['metadata']['zone_labels'] ?? $ki['errors'], JSON_UNESCAPED_UNICODE));
$weightInCell = "\tZone 1\tZone 2\n\t\"Steiermark\nSüd-Burgenland\"\t\"Steiermark\nRest\"\nbis 50 kg\t€ 12,23\t€ 14,45\n";
foreach (['GW', 'PP'] as $basis) {
    // „Rest“ wird im Gewichtsimport wie bisher mit Leerzeichen angehängt, sonst „, “.
    $r = Selection::validate($weightInCell, $basis);
    $check(!empty($r['ok']) && ($r['metadata']['zone_labels'] ?? null) === [1=>'Steiermark, Süd-Burgenland', 2=>$basis === 'GW' ? 'Steiermark Rest' : 'Steiermark, Rest'], 'Gewicht Umbruch in Zelle '.$basis.': '.json_encode($r['metadata']['zone_labels'] ?? $r['errors'], JSON_UNESCAPED_UNICODE));
}
// PLZ-Liste mit Umbruch in einer Zelle ist eine PLZ-Liste.
$check(FreightMatrixZoneText::isPostal("8000-8999\n9000-9999") && FreightMatrixZoneText::label("8000-8999\n9000-9999") === '8000-8999, 9000-9999', 'PLZ-Liste mit Umbruch.');
$check(FreightMatrixZoneText::label("  Steiermark \r\n\n Süd-Burgenland ") === 'Steiermark, Süd-Burgenland', 'Leere Zeilen in der Zelle.');
$check(FreightMatrixZoneText::label("10-28,\n70-75,\n88-94") === '10-28, 70-75, 88-94' && FreightMatrixZoneText::label("Steiermark,\nSüd-Burgenland") === 'Steiermark, Süd-Burgenland', 'Vorhandenes Komma vor dem Umbruch verdoppelt.');

if ($failures) {
    fwrite(STDERR, 'FEHLER ('.count($failures).' von '.$checks.")\n- ".implode("\n- ", $failures)."\n");
    exit(1);
}
echo 'OK: '.$checks." Prüfungen (Nutzertabellen 10.11.2026: Mengen, KI-Weg, Zonentexte, PLZ-Bereiche, Punkt-PLZ, Umbrüche in Zellen)\n";
