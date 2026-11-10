<?php
declare(strict_types=1);

namespace App\Services;

/** Package unit prices with upper weight limits; a single unnamed zone needs no postal-code block. */
final class FreightMatrixParcelParser
{
    public static function matches(array $lines): bool
    {
        $header = false;
        foreach ($lines as $line) {
            $cells = FreightMatrixImportSelection::cells($line);
            if (preg_match('/^Zone(?:\s+[1-9]\d*)?$/iu', $cells[1] ?? '')) { $header = true; }
            if ($header && preg_match('/^bis\b/iu', $cells[0] ?? '')) { return true; }
        }
        return false;
    }

    public static function validate(string $input, array $lines, string $basis = ''): array
    {
        $errors = $zones = $postalRows = $rows = $postalDescending = [];
        $headerFound = false;
        $singleUnnamedZone = false;
        $postalStart = null;
        $hintColumn = null;
        $lastWeight = 0.0;
        $priceCount = 0;
        if ($basis !== '' && $basis !== 'PP') {
            $errors[] = 'Für Gewichtsstaffeln „bis … kg“ bitte die Preisbasis „Paketpreise“ auswählen.';
        }
        foreach ($lines as $index => $line) {
            $cells = FreightMatrixImportSelection::cells($line);
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '')) { continue; }
            if (!array_filter($cells, static fn(string $cell): bool => !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $first = $cells[0] ?? '';
            $lineNo = $index + 1;
            if (!$headerFound) {
                // As in the existing explicit import, country and load unit come
                // from the selected matrix, never from a free title/header cell.
                if (!preg_match('/^Zone(?:\s+[1-9]\d*)?$/iu', $cells[1] ?? '')) { continue; }
                $headerFound = true;
                $singleUnnamedZone = (bool)preg_match('/^Zone$/iu', $cells[1]);
                if ($singleUnnamedZone && array_filter(array_slice($cells, 2), static fn(string $cell): bool => $cell !== '')) {
                    $errors[] = 'Die Überschrift „Zone“ ohne Nummer ist nur für eine einzige Preisspalte zulässig.';
                }
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (FreightMatrixRowHint::takeHeader($cell, $column, $zones ? max($zones) : null, $hintColumn, $errors)) { continue; }
                    if ($singleUnnamedZone && $column === 1) { $cell = 'Zone 1'; }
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
            if (preg_match('/^bis\s+(\d+(?:[,.]\d{1,3})?)\s*kg$/iu', $first, $match)) {
                $weight = (float)str_replace(',', '.', $match[1]);
                if ($weight <= $lastWeight || $weight > 999999999.999) {
                    $errors[] = 'Zeile '.$lineNo.': Gewichtsgrenzen müssen positiv, eindeutig und aufsteigend sein.';
                }
                $lastWeight = $weight;
                $prices = [];
                foreach ($zones as $zone => $column) {
                    $raw = $cells[$column] ?? '';
                    $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $raw) ?? '');
                    if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Paketpreis.';
                        $prices[$zone] = null; continue;
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                    $priceCount++;
                }
                $rows[] = [
                    'line'=>$lineNo, 'row_key'=>'1', 'pallet_count'=>1,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                    'label'=>FreightMatrixCatalogService::weightTierLabel(null, $weight),
                    'weight_from_kg'=>null, 'weight_to_kg'=>$weight, 'info'=>'', 'prices'=>$prices,
                    'hint'=>FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors),
                ];
                $allowedColumns = [0, ...array_values($zones), ...($hintColumn !== null ? [$hintColumn] : [])];
            } elseif (!$rows && ($first === '' || FreightMatrixZoneText::isPostal($first))) {
                // Confirmed 09.10.2026: the compact source PLZ block starts one
                // column before its zone headings. Also accept aligned exports.
                $postalStart ??= $first === '' ? 1 : 0;
                $postal = [];
                $allowedColumns = $postalStart === 1 ? [0] : [];
                foreach ($zones as $zone => $column) {
                    $postalColumn = $column - 1 + $postalStart;
                    $allowedColumns[] = $postalColumn;
                    $cell = $cells[$postalColumn] ?? '';
                    // Nutzerentscheidung 09.11.2026: unclear PLZ are free text (checked after the loop).
                    if ($cell !== '' && FreightMatrixZoneText::isPostal($cell) && FreightMatrixZoneText::hasDescendingRange($cell)) {
                        $postalDescending[] = 'Zeile '.$lineNo.', Zone '.$zone.': PLZ-Bereich ist absteigend.';
                    }
                    $postal[] = $cell;
                }
                $postalRows[] = $postal;
            } else {
                $errors[] = 'Zeile '.$lineNo.': Erwartet wird eine Gewichtsstaffel „bis … kg“ mit Paketpreisen.';
                continue;
            }
            foreach ($cells as $column => $cell) {
                if ($cell !== '' && !in_array($column, $allowedColumns, true)) {
                    $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.';
                }
            }
        }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        if (!$rows) { $errors[] = 'Keine Paketpreiszeilen erkannt.'; }
        $labels = FreightMatrixZoneText::labels($postalRows, array_keys($zones), $errors);
        if ($labels === null) { array_push($errors, ...$postalDescending); }
        foreach ($labels === null ? array_keys($zones) : [] as $offset => $zone) {
            // The single-column package source has no geographic information.
            // Do not invent a PLZ range or weaken numbered multi-zone validation.
            if ($singleUnnamedZone && !$postalRows) { continue; }
            if (!array_filter(array_column($postalRows, $offset))) { $errors[] = 'PLZ-Zuordnung für Zone '.$zone.' fehlt.'; }
        }
        $result = [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>['Land und Lademittel werden aus den Importangaben übernommen.'],
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows),
            'price_count'=>$priceCount, 'raw'=>$input, 'schema'=>'parcel_weight_zones',
            'uses_selected_matrix_country'=>true, 'price_basis'=>'PP',
            'metadata'=>['plz_rows'=>$postalRows, 'preis'=>'Paketpreise je Paket und Gewichtsstaffel', 'is_parcel_shipping'=>1],
        ];
        return $labels === null ? $result : FreightMatrixZoneText::apply($result, $labels);
    }
}
