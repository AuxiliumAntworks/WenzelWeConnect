<?php
declare(strict_types=1);

namespace App\Services;

/** Unit prices per Einwegpalette with upper weights and explicit geographic text zones. */
final class FreightMatrixPalletWeightParser
{
    private static function cells(string $line): array
    {
        return array_map(static fn(string $cell): string => preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell, FreightMatrixImportSelection::cells($line));
    }

    public static function matches(array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match('/^EWP\s*[-–—]/iu', self::cells($line)[0] ?? '')) { return true; }
        }
        return false;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = $zones = $labels = $rows = [];
        $hintColumn = null;
        $lastWeight = 0.0;
        $priceCount = 0;
        if ($basis !== '' && $basis !== 'FP') {
            $errors[] = 'Für EWP-Gewichtsstaffeln bitte die Preisbasis „Palettenpreise“ auswählen.';
        }
        foreach ($lines as $index => $line) {
            $cells = self::cells($line);
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '' && !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $first = $cells[0] ?? '';
            $lineNo = $index + 1;
            if (!$zones) {
                if (!preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { continue; }
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (FreightMatrixRowHint::takeHeader($cell, $column, $zones ? max($zones) : null, $hintColumn, $errors)) { continue; }
                    if (!preg_match('/^Zone\s+([1-9]\d*)$/iu', $cell, $match)) {
                        $errors[] = 'Ungültige Zonenüberschrift in Spalte '.($column + 1).'.'; continue;
                    }
                    $zone = (int)$match[1];
                    if (isset($zones[$zone])) { $errors[] = 'Zone '.$zone.' kommt mehrfach vor.'; }
                    $zones[$zone] = $column;
                    if ($column !== count($zones)) { $errors[] = 'Die Zonenspalten müssen unmittelbar aufeinander folgen.'; }
                }
                continue;
            }
            if (preg_match('/^EWP\s*[-–—]\s*(\d+(?:[,.]\d{1,3})?)\s*kg$/iu', $first, $match)) {
                $weight = (float)str_replace(',', '.', $match[1]);
                if ($weight <= $lastWeight || $weight > 999999999.999) {
                    $errors[] = 'Zeile '.$lineNo.': Gewichtsgrenzen müssen positiv, eindeutig und aufsteigend sein.';
                }
                $lastWeight = $weight;
                $prices = [];
                foreach ($zones as $zone => $column) {
                    $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $cells[$column] ?? '') ?? '');
                    if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Palettenpreis.';
                        $prices[$zone] = null; continue;
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                    if (abs($prices[$zone]) > 99999999.99) { $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Palettenpreis ist zu groß.'; }
                    $priceCount++;
                }
                $rows[] = [
                    'line'=>$lineNo, 'row_key'=>'1', 'pallet_count'=>1,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                    'label'=>FreightMatrixCatalogService::weightTierLabel(null, $weight),
                    'weight_from_kg'=>null, 'weight_to_kg'=>$weight, 'info'=>'EWP', 'prices'=>$prices,
                    'hint'=>FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors),
                ];
                $allowed = [0, ...array_values($zones), ...($hintColumn !== null ? [$hintColumn] : [])];
            } elseif (!$labels && !$rows && !preg_match('/^EWP\b/iu', $first)) {
                // A blank leading cell is optional for the single region row.
                $start = $first === '' || preg_match('/^(?:PLZ|Region(?:en)?)$/iu', $first) ? 1 : 0;
                $allowed = $start === 1 ? [0] : [];
                foreach ($zones as $zone => $column) {
                    $position = $column - 1 + $start;
                    $allowed[] = $position;
                    $label = FreightMatrixZoneText::label($cells[$position] ?? '');
                    // Nutzerentscheidung 09.11.2026: in a row with free text, unclear and
                    // PLZ-like cells are text; a pure PLZ row has no storage here.
                    if (!FreightMatrixZoneText::validLabel($label)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Regionsbezeichnung fehlt oder ist ungültig (maximal 120 Zeichen).';
                    }
                    $labels[$zone] = $label;
                }
            } else {
                $errors[] = 'Zeile '.$lineNo.': Erwartet wird eine EWP-Gewichtsstaffel wie „EWP - 100kg“ mit Palettenpreisen.';
                continue;
            }
            foreach ($cells as $column => $cell) {
                if ($cell !== '' && !in_array($column, $allowed, true)) { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.'; }
            }
        }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        if (!$labels) { $errors[] = 'Die Regionsbezeichnungen der Textzonen fehlen.'; }
        elseif (FreightMatrixZoneText::allPostal($labels)) {
            $errors[] = 'Die Regionsbezeichnungen der Textzonen fehlen; reine PLZ-Angaben sind für EWP-Gewichtsstaffeln nicht vorgesehen.';
        }
        if (!$rows) { $errors[] = 'Keine EWP-Gewichtsstaffeln erkannt.'; }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>['Textzonen ohne PLZ-Zuordnung; es werden keine Postleitzahlbereiche abgeleitet.', 'Preise je Einwegpalette; kg sind Höchstgewichte je Palette. Land und Lademittel kommen aus den Importangaben.'],
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>$priceCount,
            'raw'=>$input, 'schema'=>'pallet_weight_text_zones', 'uses_selected_matrix_country'=>true, 'price_basis'=>'FP',
            'metadata'=>['zone_labels'=>$labels, 'preis'=>'Palettenpreise je Einwegpalette und Gewichtsstaffel'],
        ];
    }
}
