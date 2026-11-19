<?php
declare(strict_types=1);

namespace App\Services;



/**
 * Nutzerauftrag 11.11.2026: Tauschgebühren als Zeilen mit eigenem Preisfeld, Lademittel und Hinweis.
 *
 * Die Zeilen liegen strukturiert in data_json['swap_fees'] (Preis als Dezimalzeichenkette, Grundlage
 * für das geplante Preiserhöhungstool). Der bisherige Inhalt (content) wird daraus beim Speichern
 * erzeugt („€ 2,06 pro Europalette (Hinweis)“, danach der Freitext), damit alle PDF-Wege unverändert
 * bleiben. Stimmt der Inhalt nicht mehr mit dem gespeicherten Hash überein (Altbestand oder anderer
 * Schreibweg), wird der Inhalt beim Öffnen nur als Vorschlag in Zeilen zerlegt – gespeichert wird erst
 * durch den Nutzer.
 */
final class OfferSwapFeeService
{
    public const CODE = 'surcharge.swap_fees';
    public const KEY = 'swap_fees';
    public const PRESENT = 'swap_fees_present';
    public const MAX_ROWS = 200;
    private const NUMBER = '(\d{1,3}(?:\.\d{3})+(?:,\d{1,3})?|\d+(?:[.,]\d{1,3})?)';

    public static function applies(array $block): bool
    {
        foreach (['block_code', 'library_code', 'code'] as $key) {
            if (strtolower(trim((string)($block[$key] ?? ''))) === self::CODE) {
                return true;
            }
        }
        return false;
    }

    /** Aktive Lademittel-Stammdaten (Code, Name) für Auswahl und Code-Zuordnung. */
    public static function catalog(\PDO $pdo): array
    {
        if (!\App\Core\DatabaseSchema::tableExists($pdo, 'freight_pallet_types')) {
            return [];
        }
        return $pdo->query('SELECT code, name FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Zustand für die Bausteinbearbeitung aus dem gespeicherten Datensatz. Liest data_json direkt, weil
     * OfferBlockDataService::instanceData() nur bekannte Schlüssel weitergibt (Korrektur 11.11.2026).
     * @return array{rows: array, text: string, suggested: bool}
     */
    public static function editorStateForBlock(array $block): array
    {
        $data = json_decode((string)($block['data_json'] ?? ''), true);
        return self::editorState((string)($block['content'] ?? ''), is_array($data) ? $data : []);
    }

    /** @return array{rows: list<array{loading_unit_code:string,loading_unit:string,price:string,note:string}>, text: string, suggested: bool} */
    public static function editorState(string $content, array $data): array
    {
        $content = trim($content);
        $stored = $data[self::KEY] ?? null;
        if (is_array($stored) && is_string($stored['content_sha256'] ?? null)
            && hash_equals($stored['content_sha256'], hash('sha256', $content))) {
            return [
                'rows' => self::normalizeRows($stored['rows'] ?? []),
                'text' => is_string($stored['text'] ?? null) ? $stored['text'] : '',
                'suggested' => false,
            ];
        }
        [$rows, $text] = self::parse($content);
        return ['rows' => $rows, 'text' => $text, 'suggested' => $rows !== []];
    }

    /**
     * Zerlegt bisherigen Text in erkannte Preiszeilen und verbleibenden Freitext.
     * @return array{0: list<array{loading_unit_code:string,loading_unit:string,price:string,note:string}>, 1: string}
     */
    public static function parse(string $content): array
    {
        $content = trim($content);
        if ($content === '') {
            return [[], ''];
        }
        if (!editorjs_is_json($content)) {
            $rows = [];
            $rest = [];
            foreach (preg_split('/\R/u', $content) ?: [] as $line) {
                $row = self::rowFromLine(self::plainText($line));
                if ($row !== null) { $rows[] = $row; } elseif (trim($line) !== '') { $rest[] = $line; }
            }
            return $rows ? [$rows, trim(implode("\n", $rest))] : [[], $content];
        }
        $document = json_decode($content, true);
        $rows = [];
        $rest = [];
        foreach ($document['blocks'] as $block) {
            $isParagraph = is_array($block) && ($block['type'] ?? '') === 'paragraph';
            $plain = $isParagraph ? self::plainText((string)($block['data']['text'] ?? '')) : null;
            if ($plain === '') {
                continue;
            }
            $row = $plain !== null ? self::rowFromLine($plain) : null;
            if ($row !== null) { $rows[] = $row; } else { $rest[] = $block; }
        }
        if (!$rows) {
            return [[], $content];
        }
        if (!$rest) {
            return [$rows, ''];
        }
        $document['blocks'] = array_values($rest);
        return [$rows, (string)json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
    }

    /** @return ?array{loading_unit_code:string,loading_unit:string,price:string,note:string} */
    public static function rowFromLine(string $line): ?array
    {
        $line = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
        if (preg_match('/^(?:€|EUR)\s*'.self::NUMBER.'\s*(?:pro|je)\s+([^()|]+?)\s*(?:\(\s*(.*?)\s*\))?\s*$/iu', $line, $m)) {
            $price = self::normalizePrice($m[1]);
            $unit = trim($m[2]);
            $note = trim($m[3] ?? '');
        } elseif (preg_match('/^(?:pro|je)\s+([^()|]+?)\s*\|\s*(?:€|EUR)\s*'.self::NUMBER.'\s*$/iu', $line, $m)) {
            $price = self::normalizePrice($m[2]);
            $unit = trim($m[1]);
            $note = '';
        } else {
            return null;
        }
        if ($price === null || $unit === '') {
            return null;
        }
        return ['loading_unit_code' => '', 'loading_unit' => $unit, 'price' => $price, 'note' => $note];
    }

    /** Dezimalzeichenkette mit Punkt und höchstens drei Nachkommastellen, sonst null. */
    public static function normalizePrice(string $value): ?string
    {
        $value = str_replace([' ', "\u{00A0}", '€'], '', trim($value));
        if ($value === '') {
            return null;
        }
        if (str_contains($value, ',')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $value, $m)) {
            return null;
        }
        $integer = ltrim($m[1], '0') ?: '0';
        $decimals = rtrim($m[2] ?? '', '0');
        $decimals = str_pad($decimals, 2, '0');
        return $integer.'.'.$decimals;
    }

    /** „€ 3,00“, eine dritte Nachkommastelle nur wenn vorhanden („€ 1,114“). */
    public static function formatPrice(string $price): string
    {
        [$integer, $decimals] = array_pad(explode('.', $price, 2), 2, '');
        $decimals = str_pad(substr($decimals, 0, 3), 2, '0');
        return '€ '.number_format((float)$integer, 0, ',', '.').','.$decimals;
    }

    public static function rowText(array $row): string
    {
        $text = self::formatPrice((string)$row['price']).' pro '.trim((string)$row['loading_unit']);
        $note = trim((string)($row['note'] ?? ''));
        return $note !== '' ? $text.' ('.$note.')' : $text;
    }

    /** Inhalt wie bisher: je Zeile ein Absatz, danach der Freitext. Ohne Zeilen bleibt der Freitext unverändert. */
    public static function compose(array $rows, string $text): string
    {
        $text = trim($text);
        if (!$rows) {
            return $text;
        }
        $blocks = [];
        foreach ($rows as $row) {
            $blocks[] = ['type' => 'paragraph', 'data' => ['text' => e(self::rowText($row))]];
        }
        if ($text !== '') {
            if (editorjs_is_json($text)) {
                $decoded = json_decode($text, true);
                foreach ($decoded['blocks'] as $block) { $blocks[] = $block; }
            } else {
                foreach (preg_split('/\R/u', $text) ?: [] as $line) {
                    if (trim($line) !== '') { $blocks[] = ['type' => 'paragraph', 'data' => ['text' => e(trim($line))]]; }
                }
            }
        }
        return (string)json_encode(['blocks' => $blocks], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<int,array{code?:string,name?:string}> $catalog aktive Lademittel-Stammdaten
     * @return list<array{loading_unit_code:string,loading_unit:string,price:string,note:string}>
     * @throws OfferSwapFeeValidationException bei unvollständigen oder ungültigen Zeilen
     */
    public static function rowsFromPost(array $post, array $catalog = []): array
    {
        $posted = $post[self::KEY] ?? [];
        if (!is_array($posted)) {
            throw new OfferSwapFeeValidationException('Ungültige Tauschgebühren-Zeilen.');
        }
        $byName = [];
        foreach ($catalog as $item) {
            $name = trim((string)($item['name'] ?? ''));
            if ($name !== '') { $byName[mb_strtolower($name)] = (string)($item['code'] ?? ''); }
        }
        $rows = [];
        $position = 0;
        foreach ($posted as $row) {
            if (!is_array($row)) { continue; }
            $position++;
            $unit = trim(preg_replace('/\s+/u', ' ', (string)($row['loading_unit'] ?? '')) ?? '');
            $priceInput = trim((string)($row['price'] ?? ''));
            $note = trim(preg_replace('/\s+/u', ' ', (string)($row['note'] ?? '')) ?? '');
            if ($unit === '' && $priceInput === '' && $note === '') {
                continue;
            }
            if ($unit === '') {
                throw new OfferSwapFeeValidationException('Zeile '.$position.': Bitte das Lademittel angeben.');
            }
            $price = self::normalizePrice($priceInput);
            if ($price === null) {
                throw new OfferSwapFeeValidationException('Zeile '.$position.': Bitte einen gültigen Preis mit höchstens drei Nachkommastellen angeben.');
            }
            if (mb_strlen($unit) > 120 || mb_strlen($note) > 250) {
                throw new OfferSwapFeeValidationException('Zeile '.$position.': Lademittel oder Hinweis ist zu lang.');
            }
            $rows[] = [
                'loading_unit_code' => $byName[mb_strtolower($unit)] ?? '',
                'loading_unit' => $unit,
                'price' => $price,
                'note' => $note,
            ];
            if (count($rows) > self::MAX_ROWS) {
                throw new OfferSwapFeeValidationException('Es sind höchstens '.self::MAX_ROWS.' Tauschgebühren-Zeilen möglich.');
            }
        }
        return $rows;
    }

    /**
     * Speichern im Angebotsbaustein und im Bausteinstandard. Ältere offene Formulare ohne Marker
     * speichern den Inhalt wie bisher; die Zeilen werden dann beim nächsten Öffnen erneut vorgeschlagen.
     * @return array{0: string, 1: array}
     */
    public static function forSave(array $block, string $content, array $data, array $post, array $catalog = []): array
    {
        if (!self::applies($block) || !array_key_exists(self::PRESENT, $post)) {
            return [$content, $data];
        }
        $rows = self::rowsFromPost($post, $catalog);
        $text = trim($content);
        $composed = self::compose($rows, $text);
        $data[self::KEY] = [
            'rows' => $rows,
            'text' => $text,
            'content_sha256' => hash('sha256', $composed),
        ];
        return [$composed, $data];
    }

    /** @return list<array{loading_unit_code:string,loading_unit:string,price:string,note:string}> */
    public static function normalizeRows(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $price = self::normalizePrice((string)($row['price'] ?? ''));
            $unit = trim((string)($row['loading_unit'] ?? ''));
            if ($price === null || $unit === '') { continue; }
            $result[] = [
                'loading_unit_code' => trim((string)($row['loading_unit_code'] ?? '')),
                'loading_unit' => $unit,
                'price' => $price,
                'note' => trim((string)($row['note'] ?? '')),
            ];
        }
        return $result;
    }

    /** Eingabewert im Formular: „2,06“ bzw. „1,114“. */
    public static function priceInputValue(string $price): string
    {
        return substr(self::formatPrice($price), strlen('€ '));
    }

    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(str_replace("\u{00A0}", ' ', $text));
    }
}
