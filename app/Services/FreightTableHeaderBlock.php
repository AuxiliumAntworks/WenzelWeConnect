<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Angabenblock der vom Generator erzeugten Frachttabelle (Nutzerauftrag 25.11.2026).
 *
 * Beginnt der eingefügte Tabellentext mit der Kennung „WeConnect-Frachttabelle“, stehen darunter die Angaben
 * (Preisart, Lademittel, Gewicht von/bis, Höhe, Notiz) und danach die eigentliche Tabelle ab der Zeile mit „Zone 1“.
 * {@see strip()} entfernt den Block, damit beide Importwege (Matrix importieren, Mit KI erkennen) unverändert die
 * Tabelle erhalten. {@see values()} liefert die Angaben für die Vorbelegung (Gegenstück im Browser:
 * freight-matrix-ai-import.js). Texte ohne Kennung bleiben unverändert.
 */
final class FreightTableHeaderBlock
{
    public static function strip(string $text): string
    {
        $parsed = self::parse($text);
        return $parsed === null ? $text : $parsed['table'];
    }

    /** @return array{price_basis:string,load_unit_code:string,weight_from:string,weight_to:string,height_cm:string}|null */
    public static function values(string $text): ?array
    {
        $parsed = self::parse($text);
        return $parsed === null ? null : $parsed['values'];
    }

    /** @return array{values:array<string,string>,table:string}|null */
    private static function parse(string $text): ?array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $records = self::records($normalized);
        $first = null;
        foreach ($records as $index => $record) {
            if (implode('', array_map('trim', $record['cells'])) === '') { continue; }
            $first = $index;
            break;
        }
        if ($first === null || trim($records[$first]['cells'][0] ?? '') !== FreightTableGeneratorService::MARKER) { return null; }
        $values = ['price_basis' => '', 'load_unit_code' => '', 'weight_from' => '', 'weight_to' => '', 'height_cm' => ''];
        $tableOffset = null;
        foreach (array_slice($records, $first + 1, null, true) as $record) {
            $cells = array_map('trim', $record['cells']);
            if (preg_grep('/^Zone\s+1$/iuD', $cells)) { $tableOffset = $record['offset']; break; }
            $label = $cells[0] ?? '';
            $value = $cells[1] ?? '';
            if ($label === 'Preisart' && preg_match('/\((FP|VP|PP|GW)\)\s*$/uD', $value, $match)) { $values['price_basis'] = $match[1]; }
            elseif ($label === 'Lademittel' && preg_match('/\(([^()]{1,80})\)\s*$/uD', $value, $match)) { $values['load_unit_code'] = trim($match[1]); }
            elseif ($label === 'Gewicht von/bis') {
                if (preg_match('/^([\d.,]+)\s*[–-]\s*([\d.,]+)\s*kg$/uD', $value, $match)) { [$values['weight_from'], $values['weight_to']] = [$match[1], $match[2]]; }
                elseif (preg_match('/^bis\s+([\d.,]+)\s*kg$/uD', $value, $match)) { $values['weight_to'] = $match[1]; }
                elseif (preg_match('/^ab\s+([\d.,]+)\s*kg$/uD', $value, $match)) { $values['weight_from'] = $match[1]; }
            }
            elseif ($label === 'Höhe' && preg_match('/^([\d.,]+)\s*cm$/uD', $value, $match)) { $values['height_cm'] = $match[1]; }
        }
        if ($tableOffset === null) { return ['values' => $values, 'table' => '']; }
        return ['values' => $values, 'table' => self::clearZoneRowLabels(substr($normalized, $tableOffset))];
    }

    /**
     * Die Generator-Tabelle beschriftet die Zeilen der Zonenangaben in Spalte A mit „PLZ“ bzw. „Region“ (freigegebener
     * Excel-Aufbau). Die Importparser erwarten dort eine leere Zelle; deshalb wird nur diese Beschriftung direkt unter
     * der Zonenzeile geleert. Zelleninhalte der Zonen bleiben unverändert.
     */
    private static function clearZoneRowLabels(string $table): string
    {
        $records = self::records($table);
        $result = substr($table, 0, $records[1]['offset'] ?? strlen($table));
        $index = 1;
        for (; $index < count($records); $index++) {
            $offset = $records[$index]['offset'];
            $end = $records[$index + 1]['offset'] ?? strlen($table);
            $line = substr($table, $offset, $end - $offset);
            if (!preg_match('/^(?:PLZ|Region)(?=\t)/uD', $line)) { break; }
            $result .= preg_replace('/^(?:PLZ|Region)(?=\t)/u', '', $line, 1);
        }
        return $result.substr($table, $records[$index]['offset'] ?? strlen($table));
    }

    /**
     * Zerlegt tabulatorgetrennten Text in Datensätze; Zellen in Anführungszeichen dürfen Tabulatoren und
     * Zeilenumbrüche enthalten ("" = Anführungszeichen), wie sie der Excel-Leser im Browser erzeugt.
     * @return list<array{offset:int,cells:list<string>}>
     */
    private static function records(string $text): array
    {
        $records = [];
        $cells = [];
        $cell = '';
        $start = 0;
        $quoted = false;
        $atCellStart = true;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($quoted) {
                if ($char === '"' && ($text[$i + 1] ?? '') === '"') { $cell .= '"'; $i++; }
                elseif ($char === '"') { $quoted = false; }
                else { $cell .= $char; }
                continue;
            }
            if ($char === '"' && $atCellStart) { $quoted = true; $atCellStart = false; continue; }
            if ($char === "\t") { $cells[] = $cell; $cell = ''; $atCellStart = true; continue; }
            if ($char === "\n") {
                $cells[] = $cell;
                $records[] = ['offset' => $start, 'cells' => $cells];
                $cells = [];
                $cell = '';
                $start = $i + 1;
                $atCellStart = true;
                continue;
            }
            $cell .= $char;
            $atCellStart = false;
        }
        $cells[] = $cell;
        $records[] = ['offset' => $start, 'cells' => $cells];
        return $records;
    }
}
