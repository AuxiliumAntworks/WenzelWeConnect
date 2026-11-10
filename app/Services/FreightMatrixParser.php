<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

final class FreightMatrixParser
{
    public static function normalizeText(string $text): string {
        if ($text === '') { return ''; }
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        // CSV-Dateien aus Excel/Windows kommen häufig nicht als UTF-8.
        if (!mb_check_encoding($text, 'UTF-8')) {
            $converted = @iconv('Windows-1252', 'UTF-8//IGNORE', $text);
            if ($converted !== false && $converted !== '') { $text = $converted; }
        }
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    public static function rowNumber(string $value): int {
        $value = trim($value);
        if ($value === '') { return 0; }
        if (!preg_match('/^\s*(\d+)/u', $value, $match)) { return 0; }
        return max(0, (int)$match[1]);
    }

    public static function parsePrice(string $raw): ?float {
        $raw = trim($raw);
        if ($raw === '') { return null; }
        $raw = str_replace(["\xc2\xa0", "\xe2\x82\xac", '€', 'EUR', 'eur'], ' ', $raw);
        $raw = trim($raw);
        if ($raw === '') { return null; }
        $raw = preg_replace('/[^0-9,.\-]/', '', $raw) ?? '';
        if ($raw === '' || $raw === '-' || $raw === ',' || $raw === '.') { return null; }
        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        }
        return round((float)$raw, 2);
    }

    public static function splitLines(string $text): array {
        $text = trim(self::normalizeText($text), "\r\n");
        if (trim($text) === '') { return []; }
        $lines = [];
        $current = '';
        $inQuotes = false;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($char === '"') {
                if ($inQuotes && ($i + 1) < $length && $text[$i + 1] === '"') {
                    $current .= '""';
                    $i++;
                    continue;
                }
                $inQuotes = !$inQuotes;
                $current .= $char;
                continue;
            }
            if ($char === "\n" && !$inQuotes) {
                if (trim($current) !== '') { $lines[] = rtrim($current, "\r\n"); }
                $current = '';
                continue;
            }
            $current .= $char;
        }
        if (trim($current) !== '') { $lines[] = rtrim($current, "\r\n"); }
        return $lines;
    }

    public static function detectDelimiter(array $lines): string {
        $first = (string)($lines[0] ?? '');
        if (str_contains($first, "\t")) { return "\t"; }
        if (str_contains($first, ';')) { return ';'; }
        // Komma nur verwenden, wenn die Kopfzeile eindeutig Komma-CSV ist.
        if (preg_match('/^\s*"?Zonen"?\s*,/iu', $first)) { return ','; }
        return '';
    }

    public static function splitCells(string $line, string $delimiter = ''): array {
        $line = rtrim(self::normalizeText($line), "\r\n");
        if (trim($line) === '') { return []; }
        if ($delimiter !== '') {
            $cells = str_getcsv($line, $delimiter, '"', '\\');
        } elseif (str_contains($line, "\t")) {
            $cells = str_getcsv($line, "\t", '"', '\\');
        } elseif (str_contains($line, ';')) {
            $cells = str_getcsv($line, ';', '"', '\\');
        } elseif (preg_match('/^\s*(Zonen|WP|[0-9]+)\s*,/iu', $line)) {
            $cells = str_getcsv($line, ',', '"', '\\');
        } else {
            $cells = preg_split('/\s{2,}/u', $line) ?: [$line];
        }
        return array_map(static function($v) {
            $v = trim((string)$v);
            $v = preg_replace('/^\xEF\xBB\xBF/', '', $v) ?? $v;
            return trim($v, " \t\n\r\0\x0B\"");
        }, $cells);
    }

    public static function modeLabel(string $mode): string {
        return match (strtoupper(trim($mode))) {
            'VP' => 'VP – Sendungspreis (unverändert)',
            default => 'FP – Fixpreis pro Palette',
        };
    }

    public static function headerKey(string $value): string {
        $value = mb_strtolower(trim($value));
        return preg_replace('/[^a-z0-9]+/u', '', str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $value)) ?? '';
    }

    public static function optionalWeight(string $raw): ?float {
        $raw = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $raw));
        if ($raw === '') { return null; }
        $raw = preg_replace('/[^0-9,.\-]/u', '', $raw) ?? '';
        if ($raw === '' || $raw === '-' || $raw === ',' || $raw === '.') { return null; }
        if (str_contains($raw, ',')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } elseif (preg_match('/^\-?\d{1,3}(?:\.\d{3})+$/', $raw)) {
            $raw = str_replace('.', '', $raw);
        }
        return is_numeric($raw) ? round((float)$raw, 3) : null;
    }

    public static function isCountryZoneHeader(array $cells): bool {
        $country = strtoupper(trim((string)($cells[0] ?? '')));
        if (!preg_match('/^[A-Z]{2}$/', $country)) { return false; }
        $zoneLike = 0;
        for ($i=1; $i<count($cells); $i++) {
            $cell = trim((string)$cells[$i]);
            if ($cell === '') { continue; }
            if (preg_match('/^zone\s*\d+$/iu', $cell) || preg_match('/^\d+$/u', $cell)) { $zoneLike++; }
        }
        return $zoneLike > 0;
    }

    public static function isPostalCodeRow(array $cells): bool {
        $isPlzCell = static function(string $cell): bool {
            $cell = trim(str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $cell));
            if ($cell === '') { return false; }
            $cell = preg_replace('/^\s*(plz\.?|postleitzahl|postcode|zip)\s*/iu', '', $cell) ?? $cell;
            $cell = trim($cell);
            if ($cell === '') { return false; }
            return (bool)ZoneModelService::parsePostalCodeCell($cell);
        };
        $first = mb_strtolower(trim((string)($cells[0] ?? '')));
        $first = preg_replace('/\s+/u', '', $first) ?? $first;
        $firstIsPlzLabel = in_array($first, ['', 'plz', 'plz.', 'postleitzahl', 'postcode', 'zip'], true);
        $plzLike = 0;
        $rangeLike = 0;
        $moneyLike = 0;
        $filled = 0;
        for ($i=1; $i<count($cells); $i++) {
            $cell = trim((string)$cells[$i]);
            if ($cell === '') { continue; }
            $filled++;
            if ($isPlzCell($cell)) { $plzLike++; }
            if (preg_match('/[-–—]|\R|\b(plz|postleitzahl|postcode|zip)\b/iu', $cell)) { $rangeLike++; }
            if (preg_match('/^\s*(?:€\s*)?\d{1,4}(?:[,.]\d{1,2})?\s*(?:€|EUR)?\s*$/iu', str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $cell))) { $moneyLike++; }
        }
        if ($filled === 0 || $plzLike === 0) { return false; }
        if ($firstIsPlzLabel) { return true; }
        if ($rangeLike > 0) { return true; }
        if ($moneyLike === $filled) { return false; }
        return true;
    }

    public static function validate(string $input, string $priceBasis = ''): array {
        $errors = [];
        $warnings = [];
        $lines = self::splitLines($input);
        if (!$lines) {
            return ['ok'=>false, 'errors'=>['Datei ist leer oder konnte nicht gelesen werden.'], 'warnings'=>[], 'delimiter'=>'', 'country_code'=>'', 'zone_numbers'=>[], 'rows'=>[], 'row_count'=>0, 'price_count'=>0, 'raw'=>$input, 'metadata'=>[]];
        }
    
        if (FreightMatrixPalletToll::matches($lines)) {
            return FreightMatrixPalletToll::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixBundleParser::matches($lines)) {
            return FreightMatrixBundleParser::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixDestinationParser::matches($lines)) {
            return FreightMatrixDestinationParser::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixCountryParcelParser::matches($lines)) {
            return FreightMatrixCountryParcelParser::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixPalletTierParser::matches($lines)) {
            return FreightMatrixPalletTierParser::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixPalletWeightParser::matches($lines)) {
            return FreightMatrixPalletWeightParser::validate($input, $lines, $priceBasis);
        }
        if (FreightMatrixParcelParser::matches($lines)) {
            return FreightMatrixParcelParser::validate($input, $lines, $priceBasis);
        }
        $delimiter = self::detectDelimiter($lines);
        foreach ($lines as $line) {
            $cells = self::splitCells($line, $delimiter);
            if (preg_match('/^Zone\s+[1-9]\d*$/iu', (string)($cells[0] ?? ''))
                || (($cells[0] ?? '') === '' && preg_match('/^Zone\s+[1-9]\d*$/iu', (string)($cells[1] ?? '')))
                || preg_match('/^\s*\|\s*(?:\|\s*)?Zone\s+[1-9]\d*\s*\|/iu', $line)) {
                return FreightMatrixSinglePriceParser::validate($input, $lines, $delimiter);
            }
            if (preg_match('/^Preise\s+pro\s+(?:Euro|Einweg)palette$/iu', (string)($cells[0] ?? ''))
                || preg_match('/^\s*\|\s*Preise\s+pro\s+(?:Euro|Einweg)palette\s*\|/iu', $line)) {
                return FreightMatrixEuropalletParser::validate($input, $lines, $delimiter, $priceBasis);
            }
            if (preg_match('/^Zone\s+\d+\s*:\s*$/iu', (string)($cells[0] ?? ''))) {
                return FreightMatrixZoneBlockParser::validate($input, $lines, $delimiter, $priceBasis);
            }
        }
        $metadata = [];
        $headerIndex = -1;
        $head = [];
        $schema = '';
    
        foreach ($lines as $idx => $line) {
            $cells = self::splitCells($line, $delimiter);
            if (!$cells) { continue; }
            $first = mb_strtolower(trim((string)($cells[0] ?? '')));
            $firstNorm = preg_replace('/\s+/u', ' ', $first) ?? $first;
    
            if ($firstNorm === 'zonen') {
                $headerIndex = $idx;
                $head = $cells;
                $schema = 'legacy';
                break;
            }
            if (self::isCountryZoneHeader($cells)) {
                $headerIndex = $idx;
                $head = $cells;
                $schema = 'simple_country_zones';
                $metadata['land'] = strtoupper(trim((string)$cells[0]));
                break;
            }
            if (in_array($firstNorm, ['paletten', 'ldm', 'lademeter'], true)) {
                $zoneLike = 0;
                for ($i=1; $i<count($cells); $i++) {
                    if (preg_match('/^zone\s*\d+$/iu', trim((string)$cells[$i]))) { $zoneLike++; }
                }
                if ($zoneLike > 0) {
                    $headerIndex = $idx;
                    $head = $cells;
                    $schema = $firstNorm === 'paletten' ? 'excel_metadata' : 'loading_measure';
                    if ($schema === 'loading_measure') {
                        $metadata['row_unit_label'] = $firstNorm === 'ldm' ? 'LDM' : 'Lademeter';
                    }
                    break;
                }
            }
    
            if (in_array($firstNorm, ['land','lm','lademittel','höhe','hoehe','gewicht','preis'], true)) {
                $metadata[$firstNorm] = trim((string)($cells[1] ?? ''));
                if (isset($cells[2]) && trim((string)$cells[2]) !== '') {
                    $metadata[$firstNorm.'_unit'] = trim((string)$cells[2]);
                }
            }
        }
    
        if ($headerIndex < 0) {
            $errors[] = 'Tabellenkopf nicht erkannt. Erwartet werden „Land | Zone 1 | Zone 2 …“, „Paletten | Zone 1 | Zone 2 …“, „LDM | Zone 1 | Zone 2 …“ oder das bisherige Schema „Zonen | Land | 1 | 2 …“.';
            return ['ok'=>false, 'errors'=>$errors, 'warnings'=>$warnings, 'delimiter'=>$delimiter, 'country_code'=>'', 'zone_numbers'=>[], 'rows'=>[], 'row_count'=>0, 'price_count'=>0, 'raw'=>$input, 'metadata'=>$metadata];
        }
    
        if ($schema === 'legacy') {
            $countryCode = strtoupper(substr(trim((string)($head[1] ?? '')), 0, 2));
            $zoneStart = 2;
        } elseif ($schema === 'simple_country_zones') {
            $countryCode = strtoupper(substr(trim((string)($head[0] ?? '')), 0, 2));
            $zoneStart = 1;
        } else {
            $countryRaw = (string)($metadata['land'] ?? '');
            $countryCode = strtoupper(substr(trim($countryRaw), 0, 2));
            $zoneStart = 1;
        }
        if ($schema === 'loading_measure' && $countryCode === '') {
            $warnings[] = 'Land ist nicht in der Tabelle enthalten und wird aus den Importangaben übernommen.';
        } elseif ($countryCode === '' || !preg_match('/^[A-Z]{2}$/', $countryCode)) {
            $errors[] = 'Land wurde nicht erkannt. Erwartet wird eine Metazeile „Land | PL“ oder im bisherigen Schema das Land in der Kopfzeile.';
        }
    
        // LDM-Matrizen können Land und Zonen in der ersten Zeile sowie die
        // Maßeinheit zusammen mit der ersten PLZ-Zeile in der zweiten Zeile führen:
        // AT  | Zone 1    | Zone 2
        // LDM | PLZ 86-87 | PLZ 80-85
        if ($schema === 'simple_country_zones' && isset($lines[$headerIndex + 1])) {
            $measureHead = self::splitCells($lines[$headerIndex + 1], $delimiter);
            $measureKey = mb_strtolower(trim((string)($measureHead[0] ?? '')));
            if (in_array($measureKey, ['ldm', 'lademeter'], true)) {
                $schema = 'loading_measure';
                $metadata['row_unit_label'] = $measureKey === 'ldm' ? 'LDM' : 'Lademeter';
            }
        }
    
        // Paketmatrizen dürfen einen zweizeiligen Tabellenkopf verwenden:
        // AT | Gewicht | Gewicht | Zone 1
        // Anzahl | von   | bis     | Preis
        // Für die weitere Validierung werden nur die Gewichtsspalten zu
        // eindeutigen technischen Überschriften zusammengeführt. Die Zone bleibt
        // aus der ersten Zeile erhalten.
        $hasPackageSubHeader = false;
        $packageSubHead = [];
        if ($schema === 'simple_country_zones' && isset($lines[$headerIndex + 1])) {
            $subHead = self::splitCells($lines[$headerIndex + 1], $delimiter);
            $weightParts = [];
            for ($i = 1; $i < max(count($head), count($subHead)); $i++) {
                $mainKey = self::headerKey((string)($head[$i] ?? ''));
                $subKey = self::headerKey((string)($subHead[$i] ?? ''));
                if (in_array($mainKey, ['gewicht', 'weight'], true) && in_array($subKey, ['von', 'from', 'bis', 'to'], true)) {
                    $weightParts[$subKey] = true;
                    $head[$i] = trim((string)($head[$i] ?? '').' '.(string)($subHead[$i] ?? ''));
                }
            }
            $hasPackageSubHeader = (isset($weightParts['von']) || isset($weightParts['from']))
                && (isset($weightParts['bis']) || isset($weightParts['to']));
            if ($hasPackageSubHeader) {
                $packageSubHead = $subHead;
                $metadata['is_parcel_shipping'] = 1;
            }
        }
    
        $zoneNumbers = [];
        $zoneColumns = [];
        $weightFromColumn = null;
        $weightToColumn = null;
        $infoColumn = null;
        $hintColumn = null;
        $seenZones = [];
        for ($i=$zoneStart; $i<count($head); $i++) {
            $rawZone = trim((string)$head[$i]);
            if ($rawZone === '') { continue; }
            $headerKey = self::headerKey($rawZone);
            if (in_array($headerKey, ['gewichtvon','gewichtvonkg','weightfrom','weightfromkg'], true)) { $weightFromColumn = $i; continue; }
            if (in_array($headerKey, ['gewichtbis','gewichtbiskg','weightto','weighttokg'], true)) { $weightToColumn = $i; continue; }
            // Nutzerentscheidung 09.11.2026: „Hinweis“ is the PDF row hint; Info/Bemerkung stay „Info“.
            if (in_array($headerKey, ['hinweis','hinweise'], true)) { $hintColumn = $i; continue; }
            if (in_array($headerKey, ['info','information','bemerkung'], true)) { $infoColumn = $i; continue; }
            $num = (int)preg_replace('/\D+/', '', $rawZone);
            if ($num <= 0) {
                $errors[] = 'Kopfzeile, Spalte '.($i+1).': ungültige Zone „'.$rawZone.'“.';
                continue;
            }
            if (isset($seenZones[$num])) { $errors[] = 'Zone '.$num.' kommt mehrfach vor.'; }
            $seenZones[$num] = true;
            $zoneNumbers[] = $num;
            $zoneColumns[$num] = $i;
        }
        if (!$zoneNumbers) { $errors[] = 'In der Kopfzeile wurden keine Zonennummern gefunden.'; }
        if ($hasPackageSubHeader && $zoneNumbers) {
            $packagePlzRow = [];
            $hasPackagePlz = false;
            foreach ($zoneNumbers as $zoneNumber) {
                $zoneColumn = $zoneColumns[$zoneNumber] ?? null;
                $plzCell = $zoneColumn !== null ? trim((string)($packageSubHead[$zoneColumn] ?? '')) : '';
                if ($plzCell !== '' && ZoneModelService::parsePostalCodeCell($plzCell)) { $hasPackagePlz = true; }
                else { $plzCell = ''; }
                $packagePlzRow[] = $plzCell;
            }
            if ($hasPackagePlz) { $metadata['plz_rows'][] = $packagePlzRow; }
        }
    
        $rows = [];
        $priceCount = 0;
        $dataStart = $headerIndex + 1;
        if ($hasPackageSubHeader) { $dataStart++; }
        if (isset($lines[$dataStart])) {
            $possibleSubHeader = self::splitCells($lines[$dataStart], $delimiter);
            $firstSubHeader = mb_strtolower(trim((string)($possibleSubHeader[0] ?? '')));
            if ($schema === 'legacy' && $firstSubHeader === 'paletten') { $dataStart++; }
            if (in_array($schema, ['simple_country_zones', 'loading_measure'], true)) {
                $plzRows = [];
                while (isset($lines[$dataStart])) {
                    $possiblePlzRow = self::splitCells($lines[$dataStart], $delimiter);
                    if ($hasPackageSubHeader) {
                        $packageRowKey = self::headerKey((string)($possiblePlzRow[0] ?? ''));
                        if (!in_array($packageRowKey, ['plz', 'postleitzahl', 'postcode', 'zip'], true)) { break; }
                    }
                    // Nutzerentscheidung 09.11.2026: zone rows may hold free text instead of PLZ.
                    $isTextZoneRow = in_array(self::headerKey((string)($possiblePlzRow[0] ?? '')), ['', 'plz', 'postleitzahl', 'region', 'regionen'], true)
                        && (bool)array_filter($zoneColumns, static fn(int $column): bool => FreightMatrixZoneText::hasText((string)($possiblePlzRow[$column] ?? '')));
                    // The hint column is free text and must not make a price row look like a PLZ row.
                    $plzCheckRow = $possiblePlzRow;
                    if ($hintColumn !== null) { unset($plzCheckRow[$hintColumn]); }
                    if (!$isTextZoneRow && !self::isPostalCodeRow(array_values($plzCheckRow))) { break; }
                    $plzRow = [];
                    foreach ($zoneNumbers as $zoneNumber) { $plzRow[] = (string)($possiblePlzRow[$zoneColumns[$zoneNumber]] ?? ''); }
                    $plzRows[] = $plzRow;
                    $dataStart++;
                }
                if ($plzRows) { $metadata['plz_rows'] = $plzRows; }
            }
        }
    
        foreach (array_slice($lines, $dataStart, null, true) as $lineIndex => $line) {
            $cells = self::splitCells($line, $delimiter);
            if (!$cells || count(array_filter($cells, static fn($v) => trim((string)$v) !== '')) === 0) { continue; }
            $lineNo = $lineIndex + 1;
            $rowKeyRaw = trim((string)($cells[0] ?? ''));
    
            if (OfferFreightRowLabelService::isLegacyWp($rowKeyRaw) || ($schema === 'legacy' && strtoupper(trim((string)($cells[1] ?? ''))) === 'WP')) {
                $errors[] = 'Zeile '.$lineNo.': WP wird nicht mehr importiert. Bitte eine konkrete Menge verwenden und im Angebot „ab Menge“ auswählen.';
                continue;
            }
            $palletCount = 0;
            $rowDisplayLabel = '';
            $rowMeasureValue = null;
            if ($schema === 'loading_measure') {
                $numeric = preg_replace('/[^0-9,\.\-]/u', '', $rowKeyRaw) ?? '';
                $numeric = str_replace(',', '.', $numeric);
                if ($numeric === '' || !is_numeric($numeric) || (float)$numeric <= 0) {
                    $errors[] = 'Zeile '.$lineNo.': Lademeterwert „'.$rowKeyRaw.'“ konnte nicht gelesen werden.';
                    continue;
                }
                $rowMeasureValue = round((float)$numeric, 3);
                $palletCount = count($rows) + 1;
                $rowKeyRaw = rtrim(rtrim(number_format($rowMeasureValue, 3, '.', ''), '0'), '.');
                $rowDisplayLabel = str_replace('.', ',', $rowKeyRaw).' '.trim((string)($metadata['row_unit_label'] ?? 'LDM'));
            } elseif ($schema !== 'legacy') {
                $palletCount = self::rowNumber($rowKeyRaw);
                if ($palletCount <= 0) {
                    $errors[] = 'Zeile '.$lineNo.': Nummer in der ersten Spalte „'.$rowKeyRaw.'“ konnte nicht gelesen werden.';
                    continue;
                }
                $rowKeyRaw = (string)$palletCount;
            } else {
                if ($rowKeyRaw === '') { continue; }
                $numeric = preg_replace('/[^0-9,\.\-]/u', '', $rowKeyRaw) ?? '';
                $numeric = str_replace(',', '.', $numeric);
                if ($numeric === '' || !is_numeric($numeric)) {
                    $errors[] = 'Zeile '.$lineNo.': Palettenanzahl „'.$rowKeyRaw.'“ konnte nicht gelesen werden.';
                    continue;
                }
                $palletCount = (int)round((float)$numeric);
                if ($palletCount <= 0) {
                    $errors[] = 'Zeile '.$lineNo.': Palettenanzahl muss größer als 0 sein.';
                    continue;
                }
            }
    
            $mode = 'FP';
            $priceOffset = 1;
            if ($schema === 'legacy') {
                $candidateMode = strtoupper(trim((string)($cells[1] ?? 'FP')));
                if (in_array($candidateMode, ['FP','VP'], true)) {
                    $mode = $candidateMode;
                    $priceOffset = 2;
                }
            }
    
            if ($priceBasis !== '') { $mode = $priceBasis; }

            $weightFrom = $weightFromColumn !== null ? self::optionalWeight((string)($cells[$weightFromColumn] ?? '')) : null;
            $weightTo = $weightToColumn !== null ? self::optionalWeight((string)($cells[$weightToColumn] ?? '')) : null;
            if ($weightFromColumn !== null && trim((string)($cells[$weightFromColumn] ?? '')) !== '' && $weightFrom === null) {
                $errors[] = 'Zeile '.$lineNo.': Gewicht von konnte nicht gelesen werden.';
            }
            if ($weightToColumn !== null && trim((string)($cells[$weightToColumn] ?? '')) !== '' && $weightTo === null) {
                $errors[] = 'Zeile '.$lineNo.': Gewicht bis konnte nicht gelesen werden.';
            }
            if (($weightFrom !== null && $weightFrom < 0) || ($weightTo !== null && $weightTo < 0)) {
                $errors[] = 'Zeile '.$lineNo.': Gewichtsgrenzen dürfen nicht negativ sein.';
            }
            if ($weightFrom !== null && $weightTo !== null && $weightFrom > $weightTo) {
                $errors[] = 'Zeile '.$lineNo.': Gewicht von darf nicht größer als Gewicht bis sein.';
            }
            $info = $infoColumn !== null ? trim((string)($cells[$infoColumn] ?? '')) : '';
            $hint = FreightMatrixRowHint::fromCells($cells, $hintColumn, $lineNo, $errors);
            if (mb_strlen($info) > 500) {
                $warnings[] = 'Zeile '.$lineNo.': Info wurde auf 500 Zeichen gekürzt.';
                $info = mb_substr($info, 0, 500);
            }
    
            $prices = [];
            $validPricesInRow = 0;
            foreach ($zoneNumbers as $zoneNumber) {
                $priceColumn = $zoneColumns[$zoneNumber] ?? $priceOffset;
                $raw = (string)($cells[$priceColumn] ?? '');
                $price = self::parsePrice($raw);
                if (trim($raw) !== '' && $price === null) {
                    $errors[] = 'Zeile '.$lineNo.', Zone '.$zoneNumber.': Preis „'.$raw.'“ konnte nicht gelesen werden.';
                }
                if ($price !== null) {
                    $validPricesInRow++; $priceCount++;
                }
                $prices[$zoneNumber] = $price;
            }
            if ($validPricesInRow === 0) { $warnings[] = 'Zeile '.$lineNo.': keine Preise erkannt.'; }
            $rows[] = [
                'line'=>$lineNo,
                'row_key'=>(string)$palletCount,
                'pallet_count'=>$palletCount,
                'measure_value'=>$rowMeasureValue,
                'measure_unit'=>$schema === 'loading_measure' ? (string)($metadata['row_unit_label'] ?? 'LDM') : '',
                'is_wp'=>false,
                'mode'=>$mode,
                'label'=>($rowDisplayLabel ?: (FreightMatrixCatalogService::weightTierLabel($weightFrom, $weightTo) ?: FreightMatrixCatalogService::priceRowLabel($palletCount, 'Lademittel'))),
                'weight_from_kg'=>$weightFrom,
                'weight_to_kg'=>$weightTo,
                'info'=>$info,
                'prices'=>$prices,
                'hint'=>$hint,
            ];
        }
        if (!$rows) { $errors[] = 'Keine Preiszeilen erkannt.'; }
        $zoneLabels = FreightMatrixZoneText::labels((array)($metadata['plz_rows'] ?? []), $zoneNumbers, $errors);
    
        $result = [
            'ok'=>empty($errors),
            'errors'=>$errors,
            'warnings'=>$warnings,
            'delimiter'=>$delimiter,
            'country_code'=>$countryCode,
            'zone_numbers'=>$zoneNumbers,
            'rows'=>$rows,
            'row_count'=>count($rows),
            'price_count'=>$priceCount,
            'raw'=>$input,
            'metadata'=>$metadata,
            'schema'=>$schema ?: 'excel_metadata',
        ];
        return $zoneLabels === null ? $result : FreightMatrixZoneText::apply($result, $zoneLabels);
    }


    public static function decimalOrNull($value): ?float {
        $raw = trim((string)$value);
        if ($raw === '') { return null; }
        return (float)str_replace(',', '.', $raw);
    }
}
