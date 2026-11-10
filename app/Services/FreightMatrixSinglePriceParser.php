<?php
declare(strict_types=1);

namespace App\Services;

/** A zone/PLZ table with one unit-price row and no explicit quantity column. */
final class FreightMatrixSinglePriceParser
{
    public static function validate(string $input, array $lines, string $delimiter): array
    {
        $errors = $zones = $postalRows = $rows = $postalDescending = [];
        $headerFound = false;
        $ignoredTitle = false;
        $priceCount = 0;
        $zoneStart = 0;
        $hintColumn = null;
        foreach ($lines as $index => $line) {
            $tableLine = trim($line);
            if (str_starts_with($tableLine, '|') && str_ends_with($tableLine, '|')) {
                $cells = explode('|', substr($tableLine, 1, -1));
            } else {
                $cells = FreightMatrixParser::splitCells($line, $delimiter);
            }
            $cells = array_map(static fn(string $cell): string => trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $cell)), $cells);
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '')) { continue; }
            if (str_starts_with($tableLine, '|') && !array_filter($cells, static fn(string $cell): bool => !preg_match('/^:?-+:?$/', $cell))) { continue; }
            $lineNo = $index + 1;
            if (!$headerFound) {
                $candidateStart = ($cells[0] ?? '') === '' ? 1 : 0;
                if (!preg_match('/^Zone\s+[1-9]\d*$/iu', (string)($cells[$candidateStart] ?? ''))) {
                    // The user explicitly excluded the optional title from import.
                    // It cannot supply country, load unit, dimensions or weight.
                    if ($ignoredTitle || array_filter(array_slice($cells, 1), static fn(string $cell): bool => $cell !== '')) {
                        $errors[] = 'Zeile '.$lineNo.': Vor den Zonen ist nur eine optionale Titelzeile zulässig.';
                    }
                    $ignoredTitle = true;
                    continue;
                }
                $headerFound = true;
                $zoneStart = $candidateStart;
                foreach (array_slice($cells, $zoneStart, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (FreightMatrixRowHint::takeHeader($cell, $column, $zones ? max($zones) : null, $hintColumn, $errors)) { continue; }
                    if (!preg_match('/^Zone\s+([1-9]\d*)$/iu', $cell, $zone)) { $errors[] = 'Ungültige Zonenüberschrift in Spalte '.($column + 1).'.'; continue; }
                    $number = (int)$zone[1];
                    if (isset($zones[$number])) { $errors[] = 'Zone '.$number.' kommt mehrfach vor.'; }
                    $zones[$number] = $column;
                    if ($column !== $zoneStart + count($zones) - 1) { $errors[] = 'Die Zonenspalten müssen unmittelbar aufeinander folgen.'; }
                }
                continue;
            }
            foreach ($cells as $column => $cell) {
                // The hint column belongs to the price row only (checked there).
                if ($column === $hintColumn) { continue; }
                if (!($zoneStart === 1 && $column === 0) && !in_array($column, $zones, true) && $cell !== '') { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.'; }
            }
            if ($rows) { $errors[] = 'Zeile '.$lineNo.': Für die Vorlage ohne Mengenangabe ist genau eine abschließende Preiszeile zulässig.'; continue; }
            $hasPostalLabel = (bool)array_filter($cells, static fn(string $cell): bool => (bool)preg_match('/^PLZ\b/iu', $cell));
            // Nutzerentscheidung 09.11.2026: zone rows may also hold free text;
            // with a quantity column, an empty first cell marks a zone row.
            $isZoneRow = $hasPostalLabel || ($zoneStart === 1 && ($cells[0] ?? '') === '')
                || (bool)array_filter(array_map(static fn(int $column): string => (string)($cells[$column] ?? ''), $zones), FreightMatrixZoneText::hasText(...));
            if ($isZoneRow) {
                if ($hintColumn !== null && trim((string)($cells[$hintColumn] ?? '')) !== '') { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($hintColumn + 1).'.'; }
                if ($zoneStart === 1 && ($cells[0] ?? '') !== '') { $errors[] = 'Zeile '.$lineNo.': Die Mengenspalte muss bei PLZ-Angaben leer sein.'; }
                $postal = [];
                foreach ($zones as $zone => $column) {
                    $cell = (string)($cells[$column] ?? '');
                    if ($cell !== '' && FreightMatrixZoneText::isPostal($cell) && FreightMatrixZoneText::hasDescendingRange($cell)) { $postalDescending[] = 'Zeile '.$lineNo.', Zone '.$zone.': PLZ-Bereich ist absteigend.'; }
                    $postal[] = $cell;
                }
                $postalRows[] = $postal;
                continue;
            }
            if ($zoneStart === 1 && !preg_match('/^1(?:\s+\p{L}[\p{L}\p{N}. _-]*)?$/u', (string)($cells[0] ?? ''))) {
                $errors[] = 'Zeile '.$lineNo.': Erwartet wird 1 Lademittel, zum Beispiel „1 HP“, in der ersten Spalte.';
            }
            $prices = [];
            foreach ($zones as $zone => $column) {
                $raw = (string)($cells[$column] ?? '');
                $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $raw) ?? '');
                if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                    $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Stückpreis.';
                    $prices[$zone] = null;
                    continue;
                }
                if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                $prices[$zone] = FreightMatrixParser::parsePrice($numeric);
                $priceCount++;
            }
            // Confirmed 08.10.2026: one quantity tier, 1 selected load unit,
            // with unchanged unit prices. The title does not define that unit.
            $rows[] = [
                'line'=>$lineNo, 'row_key'=>'1', 'pallet_count'=>1,
                'measure_value'=>null, 'measure_unit'=>'', 'is_wp'=>false, 'mode'=>'FP',
                'label'=>FreightMatrixCatalogService::priceRowLabel(1, 'Lademittel'),
                'weight_from_kg'=>null, 'weight_to_kg'=>null, 'info'=>'', 'prices'=>$prices,
                'hint'=>FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors),
            ];
        }
        if (!$zones) { $errors[] = 'Keine Zonennummern erkannt.'; }
        if (!$rows) { $errors[] = 'Keine Preiszeile erkannt.'; }
        $labels = FreightMatrixZoneText::labels($postalRows, array_keys($zones), $errors);
        if ($labels === null) { array_push($errors, ...$postalDescending); }
        foreach ($labels === null ? array_keys($zones) : [] as $offset => $zone) {
            if (!array_filter(array_column($postalRows, $offset))) { $errors[] = 'PLZ-Zuordnung für Zone '.$zone.' fehlt.'; }
        }
        $result = [
            'ok'=>!$errors, 'errors'=>$errors,
            'warnings'=>['Land ist nicht in der Tabelle enthalten und wird aus den Importangaben übernommen.'],
            'delimiter'=>$delimiter, 'country_code'=>'', 'zone_numbers'=>array_keys($zones),
            'rows'=>$rows, 'row_count'=>count($rows), 'price_count'=>$priceCount, 'raw'=>$input,
            'metadata'=>['plz_rows'=>$postalRows, 'preis'=>'Preis je Lademittel'], 'schema'=>'single_price_zones',
        ];
        return $labels === null ? $result : FreightMatrixZoneText::apply($result, $labels);
    }
}
