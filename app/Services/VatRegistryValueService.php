<?php
declare(strict_types=1);

namespace App\Services;

final class VatRegistryValueService
{
    public static function displayNormalizeAddress(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim($value);
        if ($value === '') { return ''; }

        // VIES liefert Straßenbezeichnungen je nach Register unterschiedlich.
        // Für die Anzeige/Formularübernahme wird daraus eine saubere deutsche Schreibweise.
        $value = preg_replace('/\bStrasse\b/iu', 'Straße', $value) ?: $value;
        $value = preg_replace('/\bStr\s*\.(?=\s|\d|,|$)/iu', 'Straße', $value) ?: $value;
        $value = preg_replace('/\bStr(?=\s+\d|\s*,|\s*$)/iu', 'Straße', $value) ?: $value;

        // Zusammengeschriebene Kurzformen: Hauptstr. 1 -> Hauptstraße 1, Hauptstr 1 -> Hauptstraße 1
        $value = preg_replace_callback('/(\p{L}{3,})str\s*\.(?=\s|\d|,|$)/iu', static function(array $m): string {
            return $m[1].'straße';
        }, $value) ?: $value;
        $value = preg_replace_callback('/(\p{L}{3,})str(?=\s+\d|\s*,|\s*$)/iu', static function(array $m): string {
            return $m[1].'straße';
        }, $value) ?: $value;

        $value = preg_replace('/[ \t]+/u', ' ', $value) ?: $value;
        return trim($value);
    }

    public static function stripWrappingQuotes(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }

        $pairs = [
            '"' => '"',
            "'" => "'",
            '„' => '“',
            '“' => '”',
            '«' => '»',
            '‹' => '›',
        ];
        $changed = true;
        while ($changed && $value !== '') {
            $changed = false;
            foreach ($pairs as $left => $right) {
                if (str_starts_with($value, $left) && str_ends_with($value, $right)) {
                    $value = trim(mb_substr($value, mb_strlen($left, 'UTF-8'), mb_strlen($value, 'UTF-8') - mb_strlen($left, 'UTF-8') - mb_strlen($right, 'UTF-8'), 'UTF-8'));
                    $changed = true;
                    break;
                }
            }
        }
        return $value;
    }

    public static function isPlaceholderValue(string $value): bool
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim($value);
        $value = function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
        if ($value === '') { return true; }

        // Reine Strich-/Punkt-/Stern-Platzhalter werden nach Entfernung der Zeichen leer.
        $compact = preg_replace('/[\s\p{P}\p{S}_]+/u', '', $value) ?: '';
        if ($compact === '') { return true; }

        return in_array($compact, [
            'NA', 'NV', 'NAVAILABLE', 'NOTAVAILABLE', 'UNAVAILABLE', 'UNKNOWN',
            'KEINEANGABE', 'NICHTVERFUEGBAR', 'NICHTVERFÜGBAR', 'NICHTBEKANNT',
        ], true);
    }

    public static function cleanRegistryValue(string $value, bool $multiline = false): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = str_replace(["\r\n", "\r"], "\n", trim($value));
        if ($value === '') { return ''; }

        if ($multiline) {
            $lines = preg_split('/\n+/u', $value) ?: [];
            $clean = [];
            foreach ($lines as $line) {
                $line = \App\Services\VatRegistryValueService::stripWrappingQuotes((string)$line);
                if ($line === '' || \App\Services\VatRegistryValueService::isPlaceholderValue($line)) { continue; }
                $clean[] = $line;
            }
            $value = implode("\n", $clean);
        } elseif (\App\Services\VatRegistryValueService::isPlaceholderValue($value)) {
            return '';
        } else {
            $value = \App\Services\VatRegistryValueService::stripWrappingQuotes($value);
        }

        return trim($value);
    }

    public static function normalizeRequestDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $value, $m)) { return $m[1]; }
        return $value;
    }

    public static function requestDateDisplay(string $value): string
    {
        $normalized = \App\Services\VatRegistryValueService::normalizeRequestDate($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $normalized, $m)) {
            return $m[3].'.'.$m[2].'.'.$m[1];
        }
        return $normalized;
    }
}
