<?php
declare(strict_types=1);

namespace App\Services;

/** Column-aligned unit prices per Euro-/Einwegpalette; keeps the established matrix contract. */
final class FreightMatrixEuropalletParser
{
    public static function isHeader(array $cells): bool
    {
        return (bool)preg_match('/^Preise\s+pro\s+(?:Euro|Einweg)palette$/iu', self::clean((string)($cells[0] ?? '')));
    }

    private static function clean(string $value): string
    {
        return trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $value));
    }

    public static function validate(string $input, array $lines, string $delimiter, string $priceBasis = '', bool $ignorePreamble = false): array
    {
        $errors = $warnings = $zones = $plzRows = $data = $sourceLines = $postalDescending = [];
        $metadata = ['lm'=>'', 'preis'=>''];
        $country = '';
        $headerFound = $pricesStarted = false;
        $seenCounts = [];
        $compactHeader = false;
        $postalColumnShift = null;
        $hintHeaderColumn = $hintColumn = null;
        $lastZoneHeaderColumn = null;
        $hints = [];
        foreach ($lines as $index => $line) {
            $tableLine = trim($line);
            if (str_starts_with($tableLine, '|') && str_ends_with($tableLine, '|')) {
                $cells = array_map(self::clean(...), explode('|', substr($tableLine, 1, -1)));
                if ($cells && !array_filter($cells, static fn(string $cell): bool => !preg_match('/^:?-+:?$/', $cell))) { continue; }
            } else {
                $cells = array_map(self::clean(...), FreightMatrixParser::splitCells($line, $delimiter));
                // A merged title is one cell even when its text contains repeated spaces.
                // Keep real tab/semicolon columns intact so unexpected values still fail.
                if (!$headerFound && !str_contains($line, "\t") && !str_contains($line, ';')
                    && preg_match('/^\s*"?Paletten\s+Tarif\s+[A-Z]{2}\b/iu', $line)) {
                    $cells = [self::clean(trim($line, "\" \t"))];
                }
            }
            if (!array_filter($cells, static fn(string $cell): bool => $cell !== '')) { continue; }
            $first = (string)($cells[0] ?? '');
            $lineNo = $index + 1;
            if (!$ignorePreamble && !$headerFound && preg_match('/^Paletten\s+Tarif\s+([A-Z]{2})\b/iu', $first, $title)) {
                if ($country !== '' && $country !== strtoupper($title[1])) { $errors[] = 'Widersprüchliche Länderangaben im Palettentarif.'; }
                $country = strtoupper($title[1]);
                $metadata['land'] = $country;
                $metadata['source_title'] = $first;
                if (preg_match('/([\d.,]+)\s*kg\b/iu', $first, $weight)) { $metadata['gewicht'] = $weight[1].' kg pro Palette'; }
                if (preg_match('/(\d+)\s*[x×]\s*(\d+)\s*[x×]\s*(\d+)\s*cm\b/iu', $first, $size)) {
                    $metadata['hoehe'] = $size[3];
                    $metadata['hoehe_unit'] = 'cm';
                    $warnings[] = 'Quellmaße pro Palette: '.$size[1].' × '.$size[2].' × '.$size[3].' cm. Maße und Gewichtsgrenze in den bestehenden Lademittel-/Matrixangaben pflegen; keine Gesamtgewichts-Preisstaffel.';
                }
                if (array_filter(array_slice($cells, 1), static fn(string $cell): bool => $cell !== '')) { $errors[] = 'Unerwartete zusätzliche Werte in der Tarifüberschrift.'; }
                continue;
            }
            $freeStart = null;
            if ($ignorePreamble && !$headerFound) {
                foreach ($cells as $column => $cell) {
                    if (preg_match('/^Zone\s*1$/iu', $cell)) { $freeStart = $column; break; }
                }
            }
            if (!$headerFound && ($ignorePreamble ? $freeStart !== null : self::isHeader($cells))) {
                $palletType = preg_match('/Einwegpalette$/iu', $first) ? 'Einwegpalette' : 'Europalette';
                $metadata['lm'] = $palletType;
                $metadata['preis'] = 'Preis pro '.$palletType;
                $headerFound = true;
                $start = $ignorePreamble ? $freeStart : (($cells[1] ?? '') !== '' ? 1 : 2);
                $compactHeader = $start < 2;
                foreach (array_slice($cells, $start, null, true) as $column => $cell) {
                    if ($cell === '') { continue; }
                    if (FreightMatrixRowHint::takeHeader($cell, $column, $lastZoneHeaderColumn, $hintHeaderColumn, $errors)) {
                        // Same header→data column mapping as the zone columns.
                        if ($hintHeaderColumn !== null) { $hintColumn = $ignorePreamble ? 2 + $hintHeaderColumn - $start : $hintHeaderColumn + ($compactHeader ? 1 : 0); }
                        continue;
                    }
                    if (!preg_match('/^Zone\s+([1-9]\d*)$/iu', $cell, $zone)) { $errors[] = 'Ungültige Zone in Spalte '.($column + 1).'.'; continue; }
                    $lastZoneHeaderColumn = $column;
                    $number = (int)$zone[1];
                    if (isset($zones[$number])) { $errors[] = 'Zone '.$number.' kommt mehrfach vor.'; }
                    $zones[$number] = $ignorePreamble ? 2 + $column - $start : $column + ($compactHeader ? 1 : 0);
                    if ($column !== $start + count($zones) - 1) { $errors[] = 'Die Zonenspalten müssen unmittelbar aufeinander folgen.'; }
                }
                continue;
            }
            if (!$headerFound && $ignorePreamble) { continue; }
            if (!$headerFound) { $errors[] = 'Zeile '.$lineNo.': Unerwartete Zeile vor der Zonenüberschrift.'; continue; }
            $isPrice = (bool)preg_match('/^[1-9]\d*$/', $first);
            if (!$isPrice && !$pricesStarted && ($compactHeader || ($first === '' && ($cells[1] ?? '') === ''))) {
                // Excel may retain the empty label cell before the PLZ columns
                // even when the zone header has a merged quantity/unit cell.
                // Keep one alignment for the entire PLZ block, including sparse rows.
                if ($postalColumnShift === null) {
                    $postalColumnShift = $compactHeader
                        ? (($first === '' && ($cells[count($zones)] ?? '') !== '') ? 1 : 2)
                        : 0;
                }
                $plz = [];
                foreach ($zones as $zone => $column) {
                    $cell = (string)($cells[$column - $postalColumnShift] ?? '');
                    // Nutzerentscheidung 09.11.2026: unclear PLZ are free text (checked after the loop).
                    if ($cell !== '' && FreightMatrixZoneText::isPostal($cell) && FreightMatrixZoneText::hasDescendingRange($cell)) {
                        $postalDescending[] = 'Zeile '.$lineNo.', Zone '.$zone.': PLZ-Bereich ist absteigend.';
                    }
                    $plz[] = $cell;
                }
                $plzRows[] = $plz;
            } elseif ($isPrice) {
                $pricesStarted = true;
                $count = (int)$first;
                if (isset($seenCounts[$count])) { $errors[] = 'Palettenanzahl '.$count.' ist doppelt vorhanden.'; }
                $seenCounts[$count] = true;
                if (!preg_match('/^Pal\.$/iu', (string)($cells[1] ?? ''))) { $errors[] = 'Zeile '.$lineNo.': Einheit „Pal.“ fehlt.'; }
                $prices = [];
                foreach ($zones as $zone => $column) {
                    $raw = (string)($cells[$column] ?? '');
                    $numeric = trim(preg_replace('/^(?:€|EUR)\s*|\s*(?:€|EUR)$/iu', '', $raw) ?? '');
                    if (!preg_match('/^-?(?:\d+(?:[.,]\d{1,2})?|\d{1,3}(?:[. ]\d{3})+(?:,\d{1,2})?)$/', $numeric)) {
                        $errors[] = 'Zeile '.$lineNo.', Zone '.$zone.': Fehlender oder ungültiger Palettenpreis.';
                    }
                    if (!str_contains($numeric, ',') && preg_match('/^-?\d{1,3}(?:[. ]\d{3})+$/', $numeric)) { $numeric = str_replace(['.', ' '], '', $numeric); }
                    $price = FreightMatrixParser::parsePrice($numeric);
                    $prices[] = $price === null ? '' : number_format($price, 2, ',', '');
                }
                $data[] = implode("\t", [$first, $priceBasis ?: 'FP', ...$prices]);
                $hints[] = FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors);
                $sourceLines[] = $lineNo;
            } else {
                $errors[] = 'Zeile '.$lineNo.': Ungültige Palettenanzahl oder unerwartete Zeile.';
            }
            $allowedColumns = array_values($zones);
            if (!$isPrice && !$pricesStarted && $compactHeader) { $allowedColumns = array_map(static fn(int $column): int => $column - $postalColumnShift, $allowedColumns); }
            else { $allowedColumns = [0, 1, ...$allowedColumns, ...($isPrice && $hintColumn !== null ? [$hintColumn] : [])]; }
            foreach ($cells as $column => $cell) {
                if (!in_array($column, $allowedColumns, true) && $cell !== '') { $errors[] = 'Zeile '.$lineNo.': Wert ohne Zonenüberschrift in Spalte '.($column + 1).'.'; }
            }
        }
        if (!$ignorePreamble && $country === '') { $errors[] = 'Land fehlt in der Überschrift „Paletten Tarif AT, …“.'; }
        if (!$zones) { $errors[] = 'Keine Zonen erkannt.'; }
        $labels = FreightMatrixZoneText::labels($plzRows, array_keys($zones), $errors);
        if ($labels === null) { array_push($errors, ...$postalDescending); }
        foreach ($labels === null ? array_keys($zones) : [] as $offset => $zone) {
            if (!array_filter(array_column($plzRows, $offset))) { $errors[] = 'PLZ-Zuordnung für Zone '.$zone.' fehlt.'; }
        }
        // Preserve original source prices; the chosen basis is metadata, never an arithmetic instruction.
        $normalized = [implode("\t", ['Zonen', $ignorePreamble ? 'AT' : $country, ...array_keys($zones)])];
        $result = FreightMatrixParser::validate(implode("\n", [...$normalized, ...$data]), $priceBasis);
        foreach ($result['rows'] as $index => &$row) { $row['line'] = $sourceLines[$index]; $row['hint'] = $hints[$index] ?? ''; }
        unset($row);
        $result['errors'] = array_merge($errors, $result['errors']);
        $result['warnings'] = array_merge($warnings, $result['warnings']);
        $result['ok'] = !$result['errors'];
        $result['metadata'] = $metadata + ['plz_rows'=>$plzRows];
        $result['raw'] = $input;
        $result['delimiter'] = $delimiter;
        $result['schema'] = 'europallet_tariff';
        return $labels === null ? $result : FreightMatrixZoneText::apply($result, $labels);
    }
}
