<?php
declare(strict_types=1);

/*
 * Nutzerauftrag 09.11.2026 (Konzept _docs/frachtmatrix-import-vereinheitlichung-konzept.md, Schritt 2):
 * Die gemeinsame Prüfung FreightMatrixLayoutImport muss aus Zellverweisen dieselben
 * speicherrelevanten Importdaten erzeugen wie der bestehende Import (Referenz aus Schritt 1).
 * Bewusste Abweichungen aus Nutzerentscheidungen sind je Fall ausdrücklich benannt.
 * Kein KI-Aufruf: Die Lagebeschreibungen stehen fest im Test.
 */

require dirname(__DIR__).'/app/bootstrap.php';
require __DIR__.'/support/freight_matrix_import_reference.php';

use App\Services\FreightMatrixAiGrid;
use App\Services\FreightMatrixLayoutImport;
use App\Services\FreightMatrixRowRule;
use App\Services\ZoneModelService;

$fixtures = __DIR__.'/fixtures/';
$reference = json_decode((string)file_get_contents($fixtures.'freight_matrix_import_reference.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
$checks = 0;

function check(bool $condition, string $message): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) { $failures[] = $message; }
}

/** Lagebeschreibung für Zonen als Spalten aus einer kompakten Angabe. */
function layout(FreightMatrixAiGrid $grid, array $spec): array
{
    $zones = [];
    foreach ($spec['zone_cols'] as $i => $column) {
        $cellColumn = $spec['zone_cell_cols'][$i] ?? $column;
        $cells = [];
        foreach ($spec['zone_rows'] ?? [] as $r) {
            if (trim((string)($grid->cells[$r][$cellColumn] ?? '')) !== '') { $cells[] = 'R'.$r.'C'.$cellColumn; }
        }
        $zones[] = ['header'=>isset($spec['header_row']) ? 'R'.$spec['header_row'].'C'.$column : null, 'cells'=>$cells];
    }
    $rows = $prices = [];
    foreach ($spec['rows'] as $r) {
        $rows[] = ['label'=>array_map(static fn(int $c): string => 'R'.$r.'C'.$c, $spec['label_cols'] ?? [1]), 'hint'=>null];
        $prices[] = array_map(static fn(int $c): ?string => trim((string)($grid->cells[$r][$c] ?? '')) === '' ? null : 'R'.$r.'C'.$c, $spec['zone_cols']);
    }
    return ['zones'=>$zones, 'rows'=>$rows, 'prices'=>$prices, 'ignored'=>$spec['ignored'] ?? []];
}

/** PLZ-Zeilen werden über die erkannten Bereiche verglichen; die Schreibweise („Plz 80-85“/„80-85“) ist nicht speicherrelevant. */
function normalize(array $projection): array
{
    if (isset($projection['metadata']['plz_rows'])) {
        $projection['metadata']['plz_rows'] = array_map(
            static fn(array $row): array => array_map(static fn($cell): string => json_encode(ZoneModelService::parsePostalCodeCell(trim(preg_replace('/(?<![\p{L}])PLZ\.?\s*/iu', '', (string)$cell) ?? ''))), $row),
            $projection['metadata']['plz_rows']
        );
        // Leere Zeilen am Ende des PLZ-Blocks sind ohne Bedeutung.
        while ($projection['metadata']['plz_rows'] && !array_filter(end($projection['metadata']['plz_rows']), static fn(string $cell): bool => $cell !== '[]')) { array_pop($projection['metadata']['plz_rows']); }
    }
    unset($projection['errors']);
    return $projection;
}

function run(string $file, string $basis, string $zoneKind, array $spec): array
{
    $grid = new FreightMatrixAiGrid((string)file_get_contents(__DIR__.'/fixtures/'.$file));
    return (new FreightMatrixLayoutImport($grid))->validate(layout($grid, $spec), $basis, $zoneKind);
}

// Fälle: Datei, Preisbasis, Zonenangaben, Lage, erwartete Abweichungen gegenüber der Referenz.
$cases = [
    ['freight_matrix_pallet_tiers.tsv', 'VP', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 7), 'zone_rows'=>[2], 'rows'=>range(3, 11)], []],
    ['freight_matrix_pallet_unit_tiers.tsv', 'FP', 'postal', ['header_row'=>1, 'zone_cols'=>[2], 'zone_rows'=>[2], 'rows'=>[3, 4]], []],
    ['freight_matrix_pallet_unit_tiers.tsv', 'VP', 'postal', ['header_row'=>1, 'zone_cols'=>[2], 'zone_rows'=>[2], 'rows'=>[3, 4]], []],
    ['freight_matrix_weight_plz.tsv', 'GW', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_rows'=>range(2, 10), 'rows'=>range(11, 30)], []],
    ['freight_matrix_weight.tsv', 'GW', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_rows'=>range(2, 4), 'rows'=>range(5, 25)], []],
    ['freight_matrix_weight_additional.tsv', 'GW', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_rows'=>range(2, 4), 'rows'=>range(5, 26)], []],
    // Bestätigte Quellform: der PLZ-Block beginnt eine Spalte vor den Zonenköpfen.
    ['freight_matrix_parcel_weight.tsv', 'PP', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_cell_cols'=>range(1, 5), 'zone_rows'=>range(2, 12), 'rows'=>range(13, 19)], []],
    ['freight_matrix_single_zone_parcel.md', 'PP', 'none', ['header_row'=>1, 'zone_cols'=>[2], 'rows'=>range(3, 9)], []],
    ['freight_matrix_inline_ldm.tsv', 'FP', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_rows'=>range(2, 12), 'rows'=>range(13, 19)], []],
    ['freight_matrix_inline_ldm.tsv', 'VP', 'postal', ['header_row'=>1, 'zone_cols'=>range(2, 6), 'zone_rows'=>range(2, 12), 'rows'=>range(13, 19)], []],
    ['freight_matrix_ibc_ldm.tsv', 'VP', 'postal', ['header_row'=>1, 'zone_cols'=>[2, 3], 'zone_rows'=>[2], 'rows'=>[3, 4], 'ignored'=>[['cells'=>'R2C1', 'reason'=>'Maße']]], []],
    ['freight_matrix_single_price_quantity.tsv', 'FP', 'postal', ['header_row'=>2, 'zone_cols'=>range(2, 7), 'zone_rows'=>range(3, 9), 'rows'=>[10]], []],
    ['freight_matrix_europallet.tsv', 'FP', 'postal', ['header_row'=>2, 'zone_cols'=>range(3, 8), 'zone_rows'=>range(3, 9), 'rows'=>range(10, 15), 'label_cols'=>[1, 2]], ['schema']],
    ['freight_matrix_ewp_text_zones.tsv', 'FP', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 7), 'zone_rows'=>[2], 'rows'=>[3, 4]], []],
    // Bewusste Abweichung (Nutzerentscheidung 09.11.2026): Zeilen einer Textzone werden mit Komma verbunden.
    ['freight_matrix_weight_regions.tsv', 'GW', 'text', ['header_row'=>1, 'zone_cols'=>range(3, 7), 'zone_rows'=>[2, 3, 4], 'rows'=>[5, 6], 'label_cols'=>[1, 2]], ['zone_labels']],
    // Nutzerbeispiele 10.11.2026: „x Lademittel“ für jede Menge neben „bis x“, zweizeilige Textzonen.
    ['freight_matrix_user_fp_tiers_20261110.tsv', 'FP', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 9), 'zone_rows'=>[2, 3], 'rows'=>range(4, 17)], []],
    ['freight_matrix_user_fp_tiers_20261110.tsv', 'VP', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 9), 'zone_rows'=>[2, 3], 'rows'=>range(4, 17)], []],
    ['freight_matrix_user_kg_text_20261110.tsv', 'GW', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 9), 'zone_rows'=>[2, 3], 'rows'=>range(4, 6)], []],
    ['freight_matrix_user_kg_text_20261110.tsv', 'PP', 'text', ['header_row'=>1, 'zone_cols'=>range(2, 9), 'zone_rows'=>[2, 3], 'rows'=>range(4, 6)], []],
];

foreach ($cases as [$file, $basis, $zoneKind, $spec, $allowed]) {
    $name = $file.'|'.$basis;
    $actual = run($file, $basis, $zoneKind, $spec);
    check(!empty($actual['ok']), $name.': nicht importfähig: '.implode(' | ', $actual['errors'] ?? []));
    if (empty($actual['ok'])) { continue; }
    $expected = normalize($reference[$name]);
    $got = normalize(freight_matrix_import_reference_project($actual));
    if (in_array('schema', $allowed, true)) { $expected['schema'] = $got['schema']; }
    if (in_array('zone_labels', $allowed, true)) { $expected['metadata']['zone_labels'] = $got['metadata']['zone_labels']; }
    foreach (['schema', 'price_basis', 'zone_numbers', 'uses_selected_matrix_country', 'metadata'] as $key) {
        check($got[$key] === $expected[$key], $name.': '.$key.' weicht ab: '.json_encode($got[$key], JSON_UNESCAPED_UNICODE).' statt '.json_encode($expected[$key], JSON_UNESCAPED_UNICODE));
    }
    check(count($got['rows']) === count($expected['rows']), $name.': Zeilenzahl '.count($got['rows']).' statt '.count($expected['rows']));
    foreach ($expected['rows'] as $i => $row) {
        $mine = $got['rows'][$i] ?? [];
        foreach ($row as $field => $value) {
            check(($mine[$field] ?? null) === $value, $name.', Zeile '.($i + 1).': '.$field.' = '.json_encode($mine[$field] ?? null, JSON_UNESCAPED_UNICODE).' statt '.json_encode($value, JSON_UNESCAPED_UNICODE));
        }
    }
}

// Bewusste Abweichung: Textzonen mit Komma verbunden.
$regions = run('freight_matrix_weight_regions.tsv', 'GW', 'text', $cases[14][3]);
check(($regions['metadata']['zone_labels'][2] ?? '') === 'Steiermark, Rest', 'Textzone 2 wird mit Komma verbunden.');

// Zonenangabe PLZ: eine unklare Angabe ist ein Fehler mit Zelle, keine stille Freitextumwandlung.
$plzAsText = run('freight_matrix_pallet_tiers.tsv', 'VP', 'postal', $cases[0][3]);
check(empty($plzAsText['ok']) && str_contains(implode(' ', $plzAsText['errors']), 'R2C2: „Graz“ ist keine eindeutige PLZ'), 'Freitext unter „PLZ“ wird mit Zelle als Fehler gemeldet.');
// Zonenangabe „keine“ mit vorhandenen Angaben ist ein Fehler.
$noneWithCells = run('freight_matrix_weight_plz.tsv', 'GW', 'none', $cases[3][3]);
check(empty($noneWithCells['ok']) && str_contains(implode(' ', $noneWithCells['errors']), 'keine Zonenangaben'), '„keine Zonenangaben“ mit belegten Zellen wird abgewiesen.');
// Fehlende Zuordnung einer Zahl im Tabellenbereich.
$missing = $cases[10][3];
unset($missing['ignored']);
$unassigned = run('freight_matrix_ibc_ldm.tsv', 'VP', 'postal', $missing);
check(empty($unassigned['ok']) && str_contains(implode(' ', $unassigned['errors']), 'Nicht zugeordnete Zahl in R2C1'), 'Nicht zugeordnete Zahl im Tabellenbereich wird gemeldet.');
// Preisbasis entscheidet: Gewichtstabelle mit „Palettenpreise“ ist keine Mengenmatrix.
$weightAsPallets = run('freight_matrix_weight.tsv', 'FP', 'postal', $cases[4][3]);
check(empty($weightAsPallets['ok']), 'kg-Zeilen werden mit „Palettenpreise“ nicht als Palettenmengen gelesen.');
// Gewichtsabhängig: reine Zahlen gelten als kg.
$bare = run('freight_matrix_weight_plz.tsv', 'GW', 'postal', $cases[3][3]);
check(($bare['rows'][0]['weight_to_kg'] ?? null) === 40.0, 'Zahl ohne Einheit gilt bei gewichtsabhängiger Matrix als kg.');
// Preis außerhalb des Schnittpunkts wird abgewiesen.
$grid = new FreightMatrixAiGrid((string)file_get_contents($fixtures.'freight_matrix_pallet_unit_tiers.tsv'));
$shifted = layout($grid, $cases[1][3]);
$shifted['prices'][0][0] = 'R4C2';
$shifted['prices'][1][0] = 'R3C2';
$swap = (new FreightMatrixLayoutImport($grid))->validate($shifted, 'FP', 'postal');
check(empty($swap['ok']) && str_contains(implode(' ', $swap['errors']), 'nicht am Schnittpunkt'), 'Vertauschte Preiszellen werden abgewiesen.');
// Doppelt verwendete Zelle.
$double = layout($grid, $cases[1][3]);
$double['rows'][1]['hint'] = 'R3C1';
$twice = (new FreightMatrixLayoutImport($grid))->validate($double, 'FP', 'postal');
check(empty($twice['ok']) && str_contains(implode(' ', $twice['errors']), 'mehrfach verwendet'), 'Doppelt verwendete Zellen werden abgewiesen.');

// Synthetisches Beispiel nach Nutzer-Screenshot 09.11.2026 (erfundene Werte): Zonen ohne „Zone N“,
// PLZ direkt als Spaltenkopf, zwei Abschnitte mit gemeinsamen Zonen (E8), Einheitenspalte rechts.
$sections = new FreightMatrixAiGrid((string)file_get_contents($fixtures.'freight_matrix_sections_synthetic.tsv'));
$zonesOnly = static fn(): array => [
    ['header'=>null, 'cells'=>['R1C2', 'R2C2']], ['header'=>null, 'cells'=>['R1C3', 'R2C3']], ['header'=>null, 'cells'=>['R1C4']],
];
$parcel = (new FreightMatrixLayoutImport($sections))->validate([
    'zones'=>$zonesOnly(),
    'rows'=>[['label'=>['R4C1'], 'hint'=>null], ['label'=>['R5C1'], 'hint'=>null]],
    'prices'=>[['R4C2', 'R4C3', 'R4C4'], ['R5C2', 'R5C3', 'R5C4']],
    'ignored'=>[['cells'=>'R6C1:R8C4', 'reason'=>'Abschnitt Euro Paletten (andere Preisbasis)']],
], 'PP', 'postal');
check(!empty($parcel['ok']) && $parcel['schema'] === 'parcel_weight_zones' && $parcel['zone_numbers'] === [1, 2, 3]
    && ($parcel['rows'][1]['weight_to_kg'] ?? null) === 31.5 && ($parcel['rows'][1]['prices'][3] ?? null) === 19.3
    && ($parcel['metadata']['plz_rows'] ?? null) === [['90-94', '86-89', '48-49'], ['80-85', '50-54', '']],
    'Abschnitt Paketpreise mit PLZ-Kopf ohne Zonennummer: '.implode(' | ', $parcel['errors'] ?? []));
$pallets = (new FreightMatrixLayoutImport($sections))->validate([
    'zones'=>$zonesOnly(),
    'rows'=>[['label'=>['R7C1'], 'hint'=>null], ['label'=>['R8C1'], 'hint'=>null]],
    'prices'=>[['R7C2', 'R7C3', 'R7C4'], ['R8C2', 'R8C3', 'R8C4']],
    'ignored'=>[['cells'=>'R4C1:R6C4', 'reason'=>'Abschnitt Paketpreise (andere Preisbasis)']],
], 'FP', 'postal');
check(!empty($pallets['ok']) && $pallets['schema'] === 'simple_country_zones' && ($pallets['rows'][1]['pallet_count'] ?? null) === 2
    && ($pallets['rows'][1]['prices'][1] ?? null) === 91.0,
    'Abschnitt Palettenpreise derselben Tabelle: '.implode(' | ', $pallets['errors'] ?? []));
// Ohne Kennzeichnung des anderen Abschnitts bleibt dessen Zahl nicht unbemerkt.
$unmarked = (new FreightMatrixLayoutImport($sections))->validate([
    'zones'=>$zonesOnly(),
    'rows'=>[['label'=>['R7C1'], 'hint'=>null], ['label'=>['R8C1'], 'hint'=>null]],
    'prices'=>[['R7C2', 'R7C3', 'R7C4'], ['R8C2', 'R8C3', 'R8C4']],
], 'FP', 'postal');
check(empty($unmarked['ok']) && str_contains(implode(' ', $unmarked['errors']), 'Nicht zugeordnete Zahl in R4C2'), 'Nicht gekennzeichneter Abschnitt wird gemeldet.');
// Falsche Preisbasis für den gewählten Abschnitt.
$wrongBasis = (new FreightMatrixLayoutImport($sections))->validate([
    'zones'=>$zonesOnly(),
    'rows'=>[['label'=>['R7C1'], 'hint'=>null], ['label'=>['R8C1'], 'hint'=>null]],
    'prices'=>[['R7C2', 'R7C3', 'R7C4'], ['R8C2', 'R8C3', 'R8C4']],
    'ignored'=>[['cells'=>'R4C1:R6C4', 'reason'=>'Abschnitt Paketpreise']],
], 'PP', 'postal');
check(empty($wrongBasis['ok']) && str_contains(implode(' ', $wrongBasis['errors']), 'keine Gewichtsstaffel'), 'Palettenabschnitt mit „Paketpreise“ wird abgewiesen.');

// Zeilenregel (E2, E3).
$rule = static fn(string $label) => FreightMatrixRowRule::parse($label);
check(($rule('bis 2,5 LDM')['unit_kind'] ?? '') === 'ldm' && ($rule('bis 2,5 LDM')['prefix'] ?? '') === 'bis', 'LDM ist ein Lademittel mit „bis“ und Dezimalzahl.');
check(($rule('ab 6 IBC')['prefix'] ?? '') === 'ab' && ($rule('ab 6 IBC')['unit_kind'] ?? '') === 'other', '„ab 6 IBC“ ist eine ab-Menge.');
check(($rule('3 Pal.')['unit_kind'] ?? '') === 'pallet', '„3 Pal.“ ist eine Palettenmenge.');
check(($rule('bis 31,5 kg')['value'] ?? null) === 31.5, '„bis 31,5 kg“ ist eine Gewichtsgrenze.');
check(($rule('EWP - 100kg')['subject'] ?? '') === 'EWP', '„EWP - 100kg“ nennt das Lademittel.');
check(($rule('Komplettladung')['kind'] ?? '') === 'full_load', 'Komplettladung wird erkannt.');
check(is_string($rule('5 t')) && is_string($rule('2 cbm')) && is_string($rule('3 €')), 't, cbm und Währung sind keine Lademittel.');
check(is_string($rule('Paket Preise')), 'Abschnittsüberschriften sind keine Preiszeilen.');

if ($failures) {
    fwrite(STDERR, "FEHLER (".count($failures)." von $checks)\n- ".implode("\n- ", $failures)."\n");
    exit(1);
}
echo "OK: $checks Prüfungen, ".count($cases)." Formate gegen die Referenz\n";
