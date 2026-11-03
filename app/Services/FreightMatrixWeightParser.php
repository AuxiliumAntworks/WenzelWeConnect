<?php
declare(strict_types=1);

namespace App\Services;

/** Shipment totals per upper weight limit and aligned postal-code or region zones. Explicit GW selection only. */
final class FreightMatrixWeightParser
{
    public static function validate(string $input, array $lines): array
    {
        $errors = $zones = $postalRows = $rows = $regionParts = [];
        $zoneStart = 1;
        $geography = null;
        $headerFound = false;
        $lastWeight = 0.0;
        $priceCount = 0;
        $additionalRowFound = false;
        $lines = self::joinBrokenPostalCells($lines);
        foreach ($lines as $index => $line) {
            $cells = array_map(static fn(string $cell): string => preg_replace('/^\*\*(.*)\*\*$/us', '$1', $cell) ?? $cell, FreightMatrixImportSelection::cells($line));
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '')) { continue; }
            if (!array_filter($cells, static fn(string $cell): bool => !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $first = $cells[$zoneStart - 1] ?? '';
            $lineNo = $index + 1;
            if (!$headerFound) {
                // As in the existing explicit import, country and load unit come
                // from the selected matrix, never from a free title/header cell.
                if (preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { $zoneStart = 1; }
                elseif (preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[2] ?? '')) { $zoneStart = 2; }
                else { continue; }
                $headerFound = true;
                foreach (array_slice($cells, $zoneStart, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (!preg_match('/^Zone\s+([1-9]\d*)$/iu', $cell, $match)) {
                        $errors[] = 'Ungültige Zonenüberschrift in Spalte '.($column + 1).'.'; continue;
                    }
                    $zone = (int)$match[1];
                    if (isset($zones[$zone])) { $errors[] = 'Zone '.$zone.' kommt mehrfach vor.'; }
                    $zones[$zone] = $column;
                    if ($column !== count($zones) + $zoneStart - 1) { $errors[] = 'Die Zonenspalten müssen unmittelbar aufeinander folgen.'; }
                }
                continue;
            }
            // The explicit GW selection supplies kg for bare spreadsheet numbers.
            $isAdditional = preg_match('/^je\s+weitere\s+100\s*kg\.?$/iuD', $first) === 1;
            if ($isAdditional || preg_match('/^(?:bis\s+)?(\d+(?:[,.]\d{1,3})?)(?:\s*kg)?$/iu', $first, $match)) {
                if ($additionalRowFound) {
                    $errors[] = 'Zeile '.$lineNo.': „je weitere 100 kg“ darf nur einmal als letzte Preiszeile stehen.';
                }
                if ($isAdditional && !$rows) {
                    $errors[] = 'Zeile '.$lineNo.': Vor „je weitere 100 kg“ muss mindestens eine Gewichtsstaffel stehen.';
                }
                $weight = $isAdditional ? null : (float)str_replace(',', '.', $match[1]);
                if (!$isAdditional && ($weight <= $lastWeight || $weight > 999999999.999)) {
                    $errors[] = 'Zeile '.$lineNo.': Gewichtsgrenzen müssen positiv, eindeutig und aufsteigend sein.';
                }
                if ($isAdditional) { $additionalRowFound = true; } else { $lastWeight = $weight; }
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
                    'line'=>$lineNo, 'row_key'=>$isAdditional ? 'je weitere 100 kg' : '1', 'pallet_count'=>1,
                    'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                    'label'=>$isAdditional ? 'je weitere 100 kg' : FreightMatrixCatalogService::weightTierLabel(null, $weight),
                    'is_additional_weight'=>$isAdditional,
                    'weight_from_kg'=>null, 'weight_to_kg'=>$weight, 'info'=>'', 'prices'=>$prices,
                ];
                $allowedColumns = [...range(0, $zoneStart - 1), ...array_values($zones)];
            } elseif (!$rows && $first === '') {
                // Preserve the source columns, including empty cells. Never shift PLZ.
                $postal = [];
                $allowedColumns = [...range(0, $zoneStart - 1), ...array_values($zones)];
                foreach ($zones as $zone => $column) {
                    $cell = $cells[$column] ?? '';
                    if ($cell !== '') {
                        // Strip only the optional label; keep source ranges and columns.
                        $cell = preg_replace('/^PLZ\.?\s+/iu', '', $cell) ?? $cell;
                        // One-, two- or four-digit PLZ, optionally as ranges of equal width and lists ("2, 3", "6, 7, 1", "8010-8059").
                        $postalItem = '(?:\d(?:\s*[-–—]\s*\d)?|\d{2}(?:\s*[-–—]\s*\d{2})?|\d{4}(?:\s*[-–—]\s*\d{4})?)';
                        $kind = preg_match('/^'.$postalItem.'(?:\s*[,;\/]\s*'.$postalItem.')*$/uD', $cell) ? 'postal' : 'region';
                        if ($geography !== null && $geography !== $kind) {
                            $errors[] = 'Zeile '.$lineNo.': PLZ-Bereiche und Regionsbezeichnungen dürfen nicht vermischt werden.';
                        }
                        $geography ??= $kind;
                        if ($kind === 'postal') {
                            preg_match_all('/(\d+)\s*[-–—]\s*(\d+)/u', $cell, $ranges, PREG_SET_ORDER);
                            foreach ($ranges as $range) {
                                if ((int)$range[1] > (int)$range[2]) { $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': PLZ-Bereich ist absteigend.'; break; }
                            }
                        } else {
                            $label = ZoneModelService::cleanCell($cell);
                            if (!preg_match('/\p{L}/u', $label) || preg_match('/[<>\x00-\x1f]|^Zone\s+\d+$|^\d/iu', $label)) {
                                $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Ungültige Regionsbezeichnung.';
                            }
                            $regionParts[$zone][] = $label;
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
        $labels = [];
        foreach (array_keys($zones) as $offset => $zone) {
            if ($geography === 'region') {
                $parts = $regionParts[$zone] ?? [];
                $label = '';
                foreach ($parts as $part) {
                    $label .= ($label === '' ? '' : (mb_strtolower($part) === 'rest' ? ' ' : ' / ')).$part;
                }
                if ($label === '' || mb_strlen($label) > 120) {
                    $errors[] = 'Regionsbezeichnung für Zone '.$zone.' fehlt oder ist zu lang (maximal 120 Zeichen).';
                }
                $labels[$zone] = $label;
            } elseif (!array_filter(array_column($postalRows, $offset))) {
                $errors[] = 'PLZ-Zuordnung für Zone '.$zone.' fehlt.';
            }
        }
        $warnings = ['Land und Lademittel werden aus den Importangaben übernommen.'];
        if ($zoneStart === 2) { $warnings[] = 'Die vorangestellte Lademittelbezeichnung wird ignoriert; die Preise bleiben unverändert.'; }
        if ($labels) { $warnings[] = 'Textzonen ohne PLZ-Zuordnung; es werden keine Postleitzahlbereiche abgeleitet.'; }
        return [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>$warnings,
            'delimiter'=>FreightMatrixParser::detectDelimiter($lines), 'country_code'=>'',
            'zone_numbers'=>array_keys($zones), 'rows'=>$rows, 'row_count'=>count($rows),
            'price_count'=>$priceCount, 'raw'=>$input, 'schema'=>$labels ? 'freight_weight_text_zones' : 'freight_weight_zones',
            'uses_selected_matrix_country'=>true, 'price_basis'=>'GW',
            'metadata'=>array_merge($labels ? ['zone_labels'=>$labels] : ['plz_rows'=>$postalRows], ['preis'=>'Gesamtpreise je Sendung und Gewichtsstaffel']),
        ];
    }

    /**
     * Excel cells with manual line breaks may arrive unquoted and split one PLZ row into
     * several lines. Rejoin only tab rows between the zone header and the first weight
     * row, and only when the parts add up to exactly the header column count.
     * Original line numbers (keys) are kept; anything else stays untouched.
     */
    private static function joinBrokenPostalCells(array $lines): array
    {
        $columns = null;
        $zoneStart = 1;
        $keys = array_keys($lines);
        for ($i = 0, $n = count($keys); $i < $n; $i++) {
            $line = $lines[$keys[$i]];
            if (!str_contains($line, "\t")) { continue; }
            $cells = FreightMatrixImportSelection::cells($line);
            if ($columns === null) {
                if (preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[1] ?? '')) { $columns = count($cells); }
                elseif (preg_match('/^Zone\s+[1-9]\d*$/iu', $cells[2] ?? '')) { $columns = count($cells); $zoneStart = 2; }
                continue;
            }
            if (($cells[$zoneStart - 1] ?? '') !== '') { break; }
            if (count($cells) >= $columns) { continue; }
            $joined = $line;
            $count = count($cells);
            $j = $i;
            while ($count < $columns && ++$j < $n) {
                $next = $lines[$keys[$j]];
                $nextCells = FreightMatrixImportSelection::cells($next);
                // A continuation starts with the rest of the broken cell, never with an empty cell.
                if (($nextCells[0] ?? '') === '' || count($nextCells) >= $columns) { break; }
                $joined .= "\n".$next;
                $count = count(FreightMatrixImportSelection::cells($joined));
            }
            if ($count !== $columns || $j === $i) { break; }
            $lines[$keys[$i]] = $joined;
            for ($k = $i + 1; $k <= $j; $k++) { unset($lines[$keys[$k]]); }
            $i = $j;
        }
        return $lines;
    }
}
