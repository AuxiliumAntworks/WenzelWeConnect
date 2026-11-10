<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Explicit price basis for new forms; already open forms keep their existing contract. */
final class FreightMatrixImportSelection
{
    public static function fromRequest(array $post): ?string
    {
        if (!array_key_exists('matrix_import_price_basis', $post)) { return null; }
        $basis = $post['matrix_import_price_basis'];
        if (!is_string($basis) || !in_array($basis, ['FP', 'VP', 'PP', 'GW'], true)) {
            throw new RuntimeException('Bitte Palettenpreise, Sendungspreise, Paketpreise oder Gewichtsabhängige Frachtmatrix auswählen.');
        }
        return $basis;
    }

    public static function cells(string $line): array
    {
        $line = trim($line, "\r\n");
        $table = trim($line);
        $cells = str_starts_with($table, '|') && str_ends_with($table, '|')
            ? explode('|', substr($table, 1, -1)) : FreightMatrixParser::splitCells($line);
        return array_map(static fn($cell): string => trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', (string)$cell)), $cells);
    }

    public static function validate(string $input, ?string $basis = null): array
    {
        if ($basis === null) { return FreightMatrixParser::validate($input); }
        if (!in_array($basis, ['FP', 'VP', 'PP', 'GW'], true)) { throw new RuntimeException('Bitte Palettenpreise, Sendungspreise, Paketpreise oder Gewichtsabhängige Frachtmatrix auswählen.'); }
        $lines = FreightMatrixParser::splitLines($input);
        if (FreightMatrixPalletToll::matches($lines)) {
            return FreightMatrixPalletToll::validate($input, $lines, $basis);
        }
        if (FreightMatrixBundleParser::matches($lines)) {
            return FreightMatrixBundleParser::validate($input, $lines, $basis);
        }
        if ($basis === 'GW') { return FreightMatrixWeightParser::validate($input, $lines); }
        if (FreightMatrixDestinationParser::matches($lines)) {
            return FreightMatrixDestinationParser::validate($input, $lines, $basis);
        }
        if (FreightMatrixCountryParcelParser::matches($lines)) {
            return FreightMatrixCountryParcelParser::validate($input, $lines, $basis);
        }
        // Nutzerentscheidung 09.11.2026: the chosen basis decides the parser. With
        // Palettenpreise/Sendungspreise, „1/bis/ab N <Lademittel>“ are quantity
        // tiers of any catalog load unit, never package weight tiers.
        if (in_array($basis, ['FP', 'VP'], true) && (FreightMatrixPalletTierParser::matches($lines) || FreightMatrixPalletTierParser::matchesAnyUnit($lines))) {
            return FreightMatrixPalletTierParser::validate($input, $lines, $basis, true);
        }
        if (FreightMatrixPalletTierParser::matches($lines)) {
            return FreightMatrixPalletTierParser::validate($input, $lines, $basis);
        }
        if (FreightMatrixPalletWeightParser::matches($lines)) {
            return FreightMatrixPalletWeightParser::validate($input, $lines, $basis);
        }
        if (FreightMatrixParcelParser::matches($lines)) {
            return FreightMatrixParcelParser::validate($input, $lines, $basis);
        }
        $parserBasis = $basis === 'PP' ? 'FP' : $basis;
        $headerIndex = null;
        $zoneStart = null;
        foreach ($lines as $index => $line) {
            foreach (self::cells($line) as $column => $cell) {
                if (preg_match('/^Zone\s*1$/iu', $cell)) { $headerIndex = $index; $zoneStart = $column; break 2; }
            }
        }
        if ($headerIndex === null) {
            $result = FreightMatrixParser::validate($input, $parserBasis);
        } else {
            // All preceding rows and free text before Zone 1 are non-authoritative.
            // Country/load unit stay with the selected matrix, never a pasted title.
            $table = array_slice($lines, $headerIndex);
            $hasPalletUnit = false;
            foreach (array_slice($table, 1) as $line) {
                if (preg_match('/^Pal\.$/iu', self::cells($line)[1] ?? '')) { $hasPalletUnit = true; break; }
            }
            if ($hasPalletUnit) {
                $result = FreightMatrixEuropalletParser::validate($input, $table, '', $parserBasis, true);
            } else {
                $head = self::cells($table[0]);
                // Technical LDM/weight columns belong to existing data schemas.
                // Only their free header/title text is ignored, not their data.
                $technical = array_filter(array_slice($head, 0, $zoneStart), static fn(string $cell): bool => (bool)preg_match('/^(?:LDM|Lademeter|Gewicht|Weight)\b/iu', $cell));
                // A blank/free row heading can carry its unit on every data row,
                // e.g. “0,5 LDM”. Route this to the established decimal LDM parser.
                $inlineLdm = $zoneStart === 1 && !$technical && (bool)array_filter(
                    array_slice($table, 1),
                    static fn(string $line): bool => (bool)preg_match('/\s(?:LDM|Lademeter)$/iu', self::cells($line)[0] ?? '')
                );
                if ($inlineLdm) { $head = ['LDM', ...array_slice($head, $zoneStart)]; }
                elseif ($zoneStart > 0 && !$technical) { $head = ['AT', ...array_slice($head, $zoneStart)]; }
                elseif ($zoneStart > 0 && !preg_match('/^(?:LDM|Lademeter)$/iu', $head[0])) { $head[0] = 'AT'; }
                $table[0] = implode("\t", $head);
                $table = array_map(static fn(string $line): string => implode("\t", self::cells($line)), $table);
                $result = FreightMatrixParser::validate(implode("\n", $table), $parserBasis);
                if ($inlineLdm) {
                    // The parser has already consumed the contiguous postal header.
                    // Its first cell may contain dimensions, e.g. an IBC size.
                    $postalHeaderEnd = 1 + count($result['metadata']['plz_rows'] ?? []);
                    foreach (array_slice($table, 1, null, true) as $index => $line) {
                        $first = self::cells($line)[0] ?? '';
                        if ($index < $postalHeaderEnd && preg_match('/^max\.?\s*\d+(?:[,.]\d+)?(?:\s*[x×]\s*\d+(?:[,.]\d+)?){2}\s*cm$/iu', $first)) { continue; }
                        if ($first === '' || preg_match('/^(?:PLZ\.?|Postleitzahl|Postcode|ZIP)$/iu', $first)) { continue; }
                        if ($index < $postalHeaderEnd) {
                            $result['errors'][] = 'Zeile '.($index + 1).': Preiszeile konnte nicht gelesen werden. Bitte Lademeter und Preise prüfen.';
                            continue;
                        }
                        if (!preg_match('/^\d+(?:[,.]\d{1,3})?\s+(?:LDM|Lademeter)$/iu', $first)) {
                            $result['errors'][] = 'Zeile '.($index + 1).': Erwartet wird eine Lademeterangabe wie „0,5 LDM“.';
                        }
                    }
                    $result['ok'] = !$result['errors'];
                }
            }
            foreach ($result['rows'] as &$row) { $row['line'] += $headerIndex; }
            unset($row);
            $result['errors'] = array_map(static fn(string $error): string => preg_replace_callback('/Zeile (\d+)/u', static fn(array $match): string => 'Zeile '.((int)$match[1] + $headerIndex), $error), $result['errors']);
            $result['country_code'] = '';
            foreach (['land','lm','lademittel','höhe','hoehe','höhe_unit','hoehe_unit','gewicht','gewicht_unit','source_title'] as $key) { unset($result['metadata'][$key]); }
            $result['warnings'] = array_values(array_filter($result['warnings'], static fn(string $warning): bool => !str_starts_with($warning, 'Quellmaße')));
            $result['warnings'][] = 'Land und Lademittel werden aus der ausgewählten Matrix übernommen; Angaben vor Zone 1 werden ignoriert.';
            $result['uses_selected_matrix_country'] = true;
        }
        $result['raw'] = $input;
        $result['price_basis'] = $basis;
        $result['metadata']['preis'] = match ($basis) {
            'PP' => 'Paketpreise je Paket und Gewichtsstaffel',
            'FP' => 'Palettenpreise',
            default => 'Sendungspreise; unverändert je Sendung',
        };
        if ($basis === 'PP') { $result['metadata']['is_parcel_shipping'] = 1; }
        return $result;
    }
}
