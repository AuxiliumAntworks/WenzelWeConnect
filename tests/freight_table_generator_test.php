<?php
declare(strict_types=1);

/*
 * Frachttabellen-Generator (Nutzerauftrag 25.11.2026, _manual/frachttabelle-generator.md):
 * 1. Eingabeprüfung und Grenzen (30 Zonen, 50 Zeilen, 1–10 Zeilen Zonenangaben).
 * 2. Rundlauf: erzeugte Struktur → Text wie der Excel-Leser im Browser (Angabenblock oben, Zellen ausgefüllt)
 *    → FreightTableHeaderBlock::strip → bestehender Importweg aus OfferFreightSaveService
 *    (FreightMatrixImportSelection::validate, Rückfall FreightMatrixRuleRecognizer) für alle Preisarten,
 *    Zonenangaben (PLZ/Freitext/keine), 1 und 3 Zeilen Zonenangaben, mit/ohne Hinweisspalte und Schlusszeile.
 * 3. Vorbelegungswerte aus dem Angabenblock; Text ohne Kennung bleibt unverändert.
 * 4. Excel-Datei: Blattschutz ohne Kennwort, gesperrte/freie Zellen, Kennung A1.
 */

use App\Services\FreightMatrixImportSelection;
use App\Services\FreightMatrixRuleRecognizer;
use App\Services\FreightTableGeneratorService as Generator;
use App\Services\FreightTableHeaderBlock;
use App\Services\FreightTableXlsxWriter;

require dirname(__DIR__).'/app/bootstrap.php';

$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void { if (!$condition) { $failures[] = $message; } };

$units = [
    'EUR' => ['code' => 'EUR', 'name' => 'Europalette', 'short_label' => 'EUP'],
    'IBC' => ['code' => 'IBC', 'name' => 'IBC-Container', 'short_label' => ''],
    'C40' => ['code' => 'C40', 'name' => "Container 40' HC", 'short_label' => "40' HC"],
];

// 1. Eingabeprüfung
$base = ['price_basis' => 'GW', 'load_unit_code' => 'EUR', 'zones' => '5', 'zone_kind' => 'postal', 'zone_rows' => '1', 'row_count' => '10', 'weight_start' => '100', 'weight_step' => '100'];
$check(Generator::normalize($base, $units)['errors'] === [], 'Gültige Grundeingabe wird abgelehnt');
foreach ([
    ['zones', '31'], ['zones', '0'], ['row_count', '51'], ['zone_rows', '11'], ['zone_rows', '0'],
    ['price_basis', 'XX'], ['load_unit_code', 'UNBEKANNT'], ['zone_kind', 'egal'], ['weight_step', '0'], ['weight_from', 'abc'],
] as [$field, $value]) {
    $errors = Generator::normalize([$field => $value] + $base, $units)['errors'];
    $check(isset($errors[$field]), 'Ungültiges '.$field.'='.$value.' nicht gemeldet');
}
$errors = Generator::normalize(['weight_from' => '500', 'weight_to' => '100'] + $base, $units)['errors'];
$check(isset($errors['weight_to']), 'Gewicht bis < von nicht gemeldet');
$errors = Generator::normalize(['row_count' => '50', 'additional_weight' => '1'] + $base, $units)['errors'];
$check(isset($errors['row_count']), '50 Zeilen + Schlusszeile nicht gemeldet');
$none = Generator::normalize(['zone_kind' => 'none', 'zone_rows' => '99'] + $base, $units);
$check($none['errors'] === [] && $none['settings']['zone_rows'] === 1, 'Zeilen Zonenangaben bei „keine“ nicht ignoriert');
$tierNone = Generator::normalize(['price_basis' => 'FP', 'zone_kind' => 'none', 'quantity_start' => '1', 'quantity_step' => '1', 'quantity_form' => 'upto'] + $base, $units)['errors'];
$check(isset($tierNone['quantity_rows.0.form']), '„bis x“ ohne Zonenangaben nicht gemeldet (Import lehnt Mengenstaffeln ohne Zonenangaben ab)');
$tierNone = Generator::normalize(['price_basis' => 'VP', 'zone_kind' => 'none', 'quantity_start' => '1', 'quantity_step' => '1', 'quantity_form' => 'exact', 'final_from_row' => '1'] + $base, $units)['errors'];
$check(isset($tierNone['quantity_rows.10.form']) && !isset($tierNone['quantity_rows.0.form']), 'Schlusszeile „ab“ ohne Zonenangaben nicht gemeldet (ältere Eingabeform)');
// Zeilenliste (Nutzerentscheidung 26.11.2026)
$listBase = ['price_basis' => 'VP', 'zone_kind' => 'text', 'quantity_start' => '1', 'quantity_step' => '1'] + $base;
$list = Generator::normalize(['quantity_rows' => [['form' => 'exact', 'quantity' => '1'], ['form' => 'from', 'quantity' => '2', 'per_unit' => '1'], ['form' => 'upto', 'quantity' => '10', 'per_unit' => '1'], ['form' => 'from', 'quantity' => '11']]] + $listBase, $units);
$check($list['errors'] === [], 'Gemischte Zeilenliste abgelehnt: '.json_encode($list['errors'], JSON_UNESCAPED_UNICODE));
$check($list['settings']['row_count'] === 4 && $list['settings']['quantity_rows'][2]['per_unit'] === false, '„je“ nur bei „ab“, Anzahl = Listenlänge');
$check(Generator::structure($list['settings'], $units['EUR'])['rows'] === ['1 EUP', 'ab 2 EUP je EUP', 'bis 10 EUP', 'ab 11 EUP'], 'Bezeichnungen der Zeilenliste: '.json_encode(Generator::structure($list['settings'], $units['EUR'])['rows'], JSON_UNESCAPED_UNICODE));
$bad = Generator::normalize(['quantity_rows' => [['form' => 'exact', 'quantity' => '5'], ['form' => 'from', 'quantity' => '5'], ['form' => 'xx', 'quantity' => '0']]] + $listBase, $units)['errors'];
$check(isset($bad['quantity_rows.1.quantity'], $bad['quantity_rows.2.form'], $bad['quantity_rows.2.quantity']) && !isset($bad['quantity_rows.0.quantity']), 'Nicht aufsteigende/ungültige Zeilen nicht am Feld gemeldet: '.json_encode($bad, JSON_UNESCAPED_UNICODE));
$tooMany = Generator::normalize(['quantity_rows' => array_map(static fn(int $q): array => ['form' => 'exact', 'quantity' => (string)$q], range(1, 51))] + $listBase, $units)['errors'];
$check(isset($tooMany['quantity_rows']), 'Mehr als 50 Zeilen nicht gemeldet');
$check(Generator::structure($list['settings'], $units['EUR'])['label_editable'] === true && Generator::structure(Generator::normalize($base, $units)['settings'], $units['EUR'])['label_editable'] === false, 'Spalte A nur bei Mengen bearbeitbar');
$hintNone = Generator::normalize(['zone_kind' => 'none', 'hint_column' => '1'] + $base, $units)['errors'];
$check(isset($hintNone['hint_column']), 'Hinweisspalte bei GW ohne Zonenangaben nicht gemeldet');
$pp = Generator::normalize(['price_basis' => 'PP', 'additional_weight' => '1'] + $base, $units)['settings'];
$check($pp['additional_weight'] === false, '„je weitere 100 kg“ darf nur bei GW gelten');
$check(Generator::unitLabel($units['C40']) === 'C40', 'Lademittel mit Leer-/Sonderzeichen nicht auf Code ausgewichen');
$check(Generator::unitLabel(['code' => 'kg', 'short_label' => '', 'name' => 'x']) === 'Lademittel', 'Einheit kg als Lademittel nicht abgefangen');

// 2. Rundlauf
$browserText = static function (array $structure, string $zoneKind): string {
    $width = 1 + count($structure['zones']) + ($structure['hint'] ? 1 : 0);
    $quote = static fn(string $text): string => preg_match('/[\t\n\r]/', $text) || str_starts_with($text, '"') ? '"'.str_replace('"', '""', $text).'"' : $text;
    $line = static fn(array $cells): string => implode("\t", array_map($quote, array_pad($cells, $width, '')));
    $lines = [$line([Generator::MARKER])];
    foreach ($structure['info'] as [$label, $value]) { $lines[] = $line([$label, $value]); }
    $lines[] = $line([]);
    $lines[] = $line(array_merge([''], $structure['zones'], $structure['hint'] ? ['Hinweis'] : []));
    for ($r = 0; $r < $structure['zone_rows']; $r++) {
        $cells = [$structure['zone_label']];
        foreach ($structure['zones'] as $index => $_) {
            $cells[] = $zoneKind === 'postal' ? (string)(1000 + 100 * $index + 10 * $r).', '.(string)(1005 + 100 * $index + 10 * $r) : 'Region '.($index + 1).'-'.($r + 1);
        }
        $lines[] = $line($cells);
    }
    foreach ($structure['rows'] as $rowIndex => $label) {
        $cells = [$label];
        foreach ($structure['zones'] as $index => $_) { $cells[] = number_format(50 + $rowIndex * 7 + $index * 3.25, 2, ',', '.'); }
        if ($structure['hint']) { $cells[] = $rowIndex === 0 ? 'zzgl. Maut' : ''; }
        $lines[] = $line($cells);
    }
    return implode("\n", $lines);
};
$importPath = static function (string $text, string $basis, string $zoneKind, array $unit): array {
    $text = FreightTableHeaderBlock::strip($text);
    $validation = FreightMatrixImportSelection::validate($text, $basis);
    $way = 'parser';
    if (empty($validation['ok'])) {
        $ruled = FreightMatrixRuleRecognizer::recognize($text, $basis, $zoneKind, $unit);
        $way = 'regeln';
        if ($ruled['ok']) { $validation = $ruled['result']; }
        elseif ($ruled['applicable']) { $validation['errors'] = $ruled['errors']; }
    }
    return [$validation, $way];
};
$cases = 0;
$ways = [];
foreach (['FP', 'VP', 'PP', 'GW'] as $basis) {
    foreach (['postal', 'text', 'none'] as $zoneKind) {
        foreach ([1, 3] as $zoneRows) {
            foreach ([false, true] as $variant) {
                if ($zoneKind === 'none' && $zoneRows === 3) { continue; }
                // Kombinationen, die der Import nicht vollständig übernimmt, lehnt der Generator ab (eigene Prüfung oben).
                if ($zoneKind === 'none' && $variant) { continue; }
                foreach (['EUR', 'IBC'] as $unitCode) {
                    $input = ['price_basis' => $basis, 'load_unit_code' => $unitCode, 'weight_from' => '0', 'weight_to' => '1000', 'height_cm' => '180',
                        'zones' => '6', 'zone_kind' => $zoneKind, 'zone_rows' => (string)$zoneRows, 'row_count' => '8',
                        'weight_start' => '50', 'weight_step' => '50', 'additional_weight' => $variant ? '1' : '',
                        'quantity_start' => '1', 'quantity_step' => '1', 'quantity_form' => $variant ? 'upto' : 'exact', 'final_from_row' => $variant ? '1' : '',
                        'hint_column' => $variant ? '1' : ''];
                    $normalized = Generator::normalize($input, $units);
                    $name = $basis.'/'.$zoneKind.'/'.$zoneRows.'/'.($variant ? 'mit' : 'ohne').'/'.$unitCode;
                    if ($normalized['errors']) { $failures[] = $name.': '.implode(' ', $normalized['errors']); continue; }
                    $structure = Generator::structure($normalized['settings'], $units[$unitCode], "Bitte netto angeben.\nZweite Zeile mit\tTab und \"Zitat\"");
                    [$validation, $way] = $importPath($browserText($structure, $zoneKind), $basis, $zoneKind, $units[$unitCode]);
                    $cases++;
                    if (empty($validation['ok'])) { $failures[] = $name.': Import abgelehnt ('.implode(' ', array_map('strval', $validation['errors'] ?? [])).')'; continue; }
                    $ways[$basis.'/'.$way] = ($ways[$basis.'/'.$way] ?? 0) + 1;
                    $zones = $validation['zone_numbers'] ?? ($validation['zones'] ?? []);
                    $rows = $validation['rows'] ?? [];
                    $check(count($zones) === 6, $name.': '.count($zones).' statt 6 Zonen');
                    $check(count($rows) === count($structure['rows']), $name.': '.count($rows).' statt '.count($structure['rows']).' Zeilen');
                    $firstPrice = $rows[0]['prices'][1] ?? ($rows[0]['prices'][0] ?? null);
                    $check($firstPrice !== null && abs((float)$firstPrice - 50.0) < 0.001, $name.': erster Preis '.var_export($firstPrice, true).' statt 50');
                    if ($zoneKind !== 'none') {
                        $zoneText = json_encode(array_diff_key($validation, ['raw' => 1, 'canonical' => 1]), JSON_UNESCAPED_UNICODE);
                        $expected = $zoneKind === 'postal' ? '1005' : 'Region 1-1';
                        $check(str_contains((string)$zoneText, $expected), $name.': Zonenangabe „'.$expected.'“ fehlt');
                        if ($zoneRows === 3) {
                            $third = $zoneKind === 'postal' ? '1020' : 'Region 1-3';
                            $check(str_contains((string)$zoneText, $third), $name.': dritte Zeile Zonenangaben („'.$third.'“) fehlt');
                        }
                    }
                    if ($variant && $basis === 'GW') {
                        $last = end($rows);
                        $check(!empty($last['is_additional_weight']), $name.': „je weitere 100 kg“ nicht als Zusatzgewicht erkannt');
                    }
                    if ($variant) {
                        $hints = array_filter(array_map(static fn(array $row): string => (string)($row['hint'] ?? ''), $rows));
                        $check(in_array('zzgl. Maut', $hints, true), $name.': Hinweisspalte nicht übernommen');
                    }
                }
            }
        }
    }
}
$check($cases === 72, 'Rundlauf: '.$cases.' statt 72 Fälle');

// 2b. Rundlauf Zeilenliste mit „ab“ mittendrin und ausdrücklichem „je“ (Nutzerentscheidung 26.11.2026)
$mixedRows = [['form' => 'exact', 'quantity' => '1'], ['form' => 'from', 'quantity' => '2', 'per_unit' => '1'], ['form' => 'upto', 'quantity' => '10'], ['form' => 'from', 'quantity' => '11'], ['form' => 'exact', 'quantity' => '15'], ['form' => 'from', 'quantity' => '20', 'per_unit' => '1']];
foreach (['FP', 'VP'] as $basis) {
    foreach (['postal', 'text'] as $zoneKind) {
        foreach (['EUR', 'IBC'] as $unitCode) {
            $normalized = Generator::normalize(['price_basis' => $basis, 'load_unit_code' => $unitCode, 'zones' => '4', 'zone_kind' => $zoneKind, 'zone_rows' => '2', 'row_count' => '6', 'quantity_start' => '1', 'quantity_step' => '1', 'hint_column' => '1', 'quantity_rows' => $mixedRows], $units);
            $name = 'Liste '.$basis.'/'.$zoneKind.'/'.$unitCode;
            if ($normalized['errors']) { $failures[] = $name.': '.implode(' ', $normalized['errors']); continue; }
            $structure = Generator::structure($normalized['settings'], $units[$unitCode]);
            [$validation, $way] = $importPath($browserText($structure, $zoneKind), $basis, $zoneKind, $units[$unitCode]);
            if (empty($validation['ok'])) { $failures[] = $name.': Import abgelehnt ('.implode(' ', array_map('strval', $validation['errors'] ?? [])).')'; continue; }
            $labels = array_column($validation['rows'], 'label');
            $perUnit = array_map(static fn(string $l): bool => App\Services\OfferFreightRowLabelService::isPerUnit($l), $labels);
            $check(count($labels) === 6, $name.': '.count($labels).' statt 6 Zeilen');
            $check($perUnit === [false, true, false, false, false, true], $name.': „je“ nur an den markierten ab-Zeilen ('.implode(' | ', $labels).')');
            $check(str_starts_with($labels[1], 'ab 2') && str_starts_with($labels[2], 'bis 10') && str_starts_with($labels[3], 'ab 11'), $name.': ab/bis-Reihenfolge ('.implode(' | ', $labels).')');
            if ($basis === 'VP') { $check(($validation['rows'][3]['info'] ?? '') === 'Sendungspreis ab der angegebenen Menge', $name.': „ab 11“ ohne „je“ ist Pauschale ('.($validation['rows'][3]['info'] ?? '').')'); }
            $ways['Liste '.$basis.'/'.$way] = ($ways['Liste '.$basis.'/'.$way] ?? 0) + 1;
        }
    }
}

// 3. Vorbelegung und unveränderter Fremdtext
$normalized = Generator::normalize(['price_basis' => 'VP', 'load_unit_code' => 'EUR', 'weight_from' => '', 'weight_to' => '1.500', 'height_cm' => '180,5', 'zones' => '2', 'zone_kind' => 'text', 'zone_rows' => '1', 'row_count' => '2', 'quantity_start' => '1', 'quantity_step' => '1', 'quantity_form' => 'exact'], $units);
$check($normalized['errors'] === [], 'Vorbelegungsfall ungültig: '.implode(' ', $normalized['errors']));
$text = $browserText(Generator::structure($normalized['settings'], $units['EUR'], 'Notiz mit Zone 1 im Text'), 'text');
$values = FreightTableHeaderBlock::values($text);
$check($values === ['price_basis' => 'VP', 'load_unit_code' => 'EUR', 'weight_from' => '', 'weight_to' => '1500', 'height_cm' => '180,5'], 'Vorbelegungswerte falsch: '.json_encode($values, JSON_UNESCAPED_UNICODE));
$check(str_starts_with(FreightTableHeaderBlock::strip($text), "\tZone 1\tZone 2"), 'Block nicht bis zur Zonenzeile entfernt (Notiz enthält „Zone 1“)');
$plain = "AT\tZone 1\tZone 2\nPLZ\t10\t20\n1 Lademittel\t72,00\t80,00";
$check(FreightTableHeaderBlock::strip($plain) === $plain && FreightTableHeaderBlock::values($plain) === null, 'Text ohne Kennung verändert');

// 4. Excel-Datei
$structure = Generator::structure(Generator::normalize(['hint_column' => '1', 'zone_rows' => '2', 'additional_weight' => '1'] + $base, $units)['settings'], $units['EUR'], 'Notiz');
$binary = FreightTableXlsxWriter::binary($structure);
$file = tempnam(sys_get_temp_dir(), 'ft-test-');
file_put_contents($file, $binary);
$zip = new ZipArchive();
$check($zip->open($file) === true, 'Excel-Datei nicht lesbar');
$sheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
$styles = (string)$zip->getFromName('xl/styles.xml');
$zip->close();
@unlink($file);
$check(str_contains($sheet, '<sheetProtection sheet="1" objects="1" scenarios="1"/>') && !str_contains($sheet, 'password'), 'Blattschutz fehlt oder hat Kennwort');
$check(str_contains($sheet, '<c r="A1" s="2" t="inlineStr"><is><t xml:space="preserve">'.Generator::MARKER.'</t>'), 'Kennung A1 fehlt');
$xml = simplexml_load_string($styles);
$locked = [];
foreach ($xml->cellXfs->xf as $index => $xf) { $locked[] = (string)$xf->protection['locked'] !== '0'; }
$styleOf = static function (string $ref) use ($sheet): ?int { return preg_match('/<c r="'.$ref.'" s="(\d+)"/', $sheet, $m) ? (int)$m[1] : null; };
$fpBinary = FreightTableXlsxWriter::binary(Generator::structure($list['settings'], $units['EUR']));
$fpFile = tempnam(sys_get_temp_dir(), 'ft-test-');
file_put_contents($fpFile, $fpBinary);
$zip->open($fpFile);
$fpSheet = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
$zip->close();
@unlink($fpFile);
$fpStyle = preg_match('/<c r="A11" s="(\d+)"/', $fpSheet, $m) ? (int)$m[1] : null;
$check($fpStyle !== null && $locked[$fpStyle] === false, 'FP: Mengenbezeichnung A11 nicht bearbeitbar');
foreach (['B9' => false, 'B10' => false, 'F11' => false, 'G11' => false, 'B21' => false, 'A11' => true, 'B8' => true, 'A1' => true, 'B6' => true] as $ref => $expectLocked) {
    $style = $styleOf($ref);
    $check($style !== null && $locked[$style] === $expectLocked, $ref.' '.($expectLocked ? 'nicht gesperrt' : 'nicht bearbeitbar'));
}

if ($failures) { fwrite(STDERR, "FEHLER:\n- ".implode("\n- ", $failures)."\n"); exit(1); }
ksort($ways);
echo 'OK: Frachttabellen-Generator, '.$cases.' Rundlauffälle ('.implode(', ', array_map(static fn($k, $v) => $k.'='.$v, array_keys($ways), $ways)).")\n";
