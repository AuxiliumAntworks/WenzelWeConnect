<?php
declare(strict_types=1);

namespace App\Services;

/** Text conversion for stored offer scales and tables, including legacy Editor.js data. */
final class OfferBlockTextParser
{
    public static function structuredLines(string $text): array {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        // Strukturfelder dürfen nicht als Editor.js-JSON gespeichert/ausgegeben werden.
        // Falls ein älterer Stand das Feld trotzdem mit Editor.js befüllt hat,
        // werden die Absatzinhalte hier wieder in reine Textzeilen zurückgeführt.
        if (function_exists('editorjs_is_json') && editorjs_is_json($text)) {
            $plain = editorjs_plain_text($text);
            $lines = [];
            foreach (preg_split('/\R/u', $plain) as $line) {
                $line = trim((string)$line);
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            return $lines;
        }

        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim((string)$line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    public static function normalizeCurrencyToken(string $value): string {
        $value = trim(strip_tags($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?: $value;
        return trim($value);
    }

    public static function rowsFromText(string $text): array {
        return self::rowsFromLines(self::structuredLines($text));
    }

    public static function rowsFromLines(array $lines): array {
        $rows = [];
        $buffer = [];

        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }

            if (str_contains($line, '|')) {
                $rows[] = array_map('trim', explode('|', $line));
                continue;
            }

            $parts = array_values(array_filter(array_map('trim', preg_split('/\R/u', $line)), static fn($v) => $v !== ''));
            if (count($parts) > 1) {
                foreach ($parts as $part) {
                    $buffer[] = $part;
                }
            } else {
                $buffer[] = $line;
            }

            // Typischer Treibstoffzuschlags-Import aus Editor.js:
            // € / 1,118 / € / 1,153 / 0%
            while (count($buffer) >= 5 && preg_match('/^(€|EUR)$/iu', self::normalizeCurrencyToken($buffer[0])) && preg_match('/^(€|EUR)$/iu', self::normalizeCurrencyToken($buffer[2]))) {
                $from = self::normalizeCurrencyToken($buffer[1]);
                $to = self::normalizeCurrencyToken($buffer[3]);
                $value = self::normalizeCurrencyToken($buffer[4]);
                $rows[] = ['€ ' . $from . ' bis € ' . $to, $value, ''];
                $buffer = array_slice($buffer, 5);
            }
        }

        if ($buffer) {
            // Allgemeiner Fallback: je 3 Werte als Staffel | Wert | Hinweis gruppieren.
            for ($i = 0; $i < count($buffer); $i += 3) {
                $row = array_slice($buffer, $i, 3);
                if ($row) {
                    $rows[] = array_map([self::class, 'normalizeCurrencyToken'], $row);
                }
            }
        }

        return $rows;
    }

    public static function rowsToText(array $rows): string {
        $out = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $out[] = implode(' | ', array_map('strval', $row));
            }
        }
        return implode("\n", $out);
    }

    public static function headersFromText(string $text, array $fallback = ['Staffel', 'Wert', 'Hinweis']): array {
        $headers = array_values(array_filter(array_map('trim', explode('|', trim($text))), static fn($v) => $v !== ''));
        if (!$headers) {
            $headers = $fallback;
        }
        return array_values(array_slice($headers, 0, 6));
    }
}
