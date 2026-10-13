<?php
declare(strict_types=1);

namespace App\Services;

/** Shipment totals per upper weight limit and aligned postal-code zones. Explicit GW selection only. */
final class FreightMatrixWeightParser
{
    public static function validate(string $input, array $lines): array
    {
        $errors = $zones = $postalRows = $rows = [];
        $headerFound = false;
        $lastWeight = 0.0;
        $priceCount = 0;
        foreach ($lines as $index => $line) {
            $cells = FreightMatrixImportSelection::cells($line);
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '')) { continue; }
            if (!array_filter($cells, static fn(string $cell): bool => !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $first = $cells[0] ?? '';
            $lineNo = $index + 1;
            if (!$headerFound) {
                // As in the existing explicit import, country and load unit come
                // from the selected matrix, never from a free title/header cell.
                if (!preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { continue; }
                $headerFound = true;
                foreach (array_slice($cells, 1, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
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
            if (preg_match('/^(?:bis\s+)?(\d+(?:[,.]\d{1,3})?)\s*kg$/iu', $first, $match)) {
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
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Frachtpreis.';
                        $prices[$zone] = null; continue;
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                    if (abs($prices[$zone]) > 99999999.99) { $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Frachtpreis ist zu groß.'; }
                    $priceCount++;
                }
                $rows[] = [
                    'line'=>$lineNo, 'row_key'=>'1', 'pallet_count'=>1,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                    'label'=>FreightMatrixCatalogService::weightTierLabel(null, $weight),
                    'weight_from_kg'=>null, 'weight_to_kg'=>$weight, 'info'=>'', 'prices'=>$prices,
                ];
                $allowedColumns = [0, ...array_values($zones)];
            } elseif (!$rows && $first === '') {
                // Preserve the source columns, including empty cells. Never shift PLZ.
                $postal = [];
                $allowedColumns = [0, ...array_values($zones)];
                foreach ($zones as $zone => $column) {
                    $cell = $cells[$column] ?? '';
                    if ($cell !== '') {
                        if (!preg_match('/^\d{2}(?:\s*[-–—]\s*\d{2})?$/u', $cell)) {
                            $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Ungültiger PLZ-Bereich (erwartet z. B. 80–85).';
                        } elseif (preg_match('/^(\d{2})\s*[-–—]\s*(\d{2})$/u', $cell, $range) && (int)$range[1] > (int)$range[2]) {
                            $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': PLZ-Bereich ist absteigend.';
                        }
                    }
                    $postal[] = $cell;
                }
                $postalRows[] = $postal;
            } else {
                $errors[] = 'Zeile '.$lineNo.': Erwartet wird eine Gewichtsstaffel „bis … kg“ mit Frachtpreisen.';
                continue;
            }
            foreach ($cells as $column => $cell) {
                if ($cell !== '' && !in_array($column, $allowedColumns, true)) {
                    $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.';
                }
            }
        }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        if (!$rows) { $errors[] = 'Keine Frachtpreiszeilen erkannt.'; }
        foreach (array_keys($zones) as $offset => $zone) {
            if (!array_filter(array_column($postalRows, $offset))) { $errors[] = 'PLZ-Zuordnung für Zone '.$zone.' fehlt.'; }
        }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>['Land und Lademittel werden aus den Importangaben übernommen.'],
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows),
            'price_count'=>$priceCount, 'raw'=>$input, 'schema'=>'freight_weight_zones',
            'uses_selected_matrix_country'=>true, 'price_basis'=>'GW',
            'metadata'=>['plz_rows'=>$postalRows, 'preis'=>'Gesamtpreise je Sendung und Gewichtsstaffel'],
        ];
    }
}
