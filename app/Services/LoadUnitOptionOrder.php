<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Nutzerauftrag 11.11.2026 (global): Jedes Dropdown mit Lademittellisten erscheint in alphabetischer Reihenfolge
 * nach der sichtbaren Bezeichnung. Deutsche Sortierregeln (Umlaute wie Grundbuchstabe, Groß-/Kleinschreibung egal),
 * Zahlen numerisch („7,45 …“ vor „13,6 …“). Betrifft nur die Anzeigereihenfolge; Codes, Bezeichnungen,
 * Vorbelegungen und die gepflegte Reihenfolge in den Einstellungen bleiben unverändert.
 */
final class LoadUnitOptionOrder
{
    private static \Collator|false|null $collator = false;

    public static function compare(string $a, string $b): int
    {
        if (self::$collator === false) {
            self::$collator = class_exists(\Collator::class) ? new \Collator('de_AT') : null;
            if (self::$collator) {
                self::$collator->setStrength(\Collator::SECONDARY);
                self::$collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
            }
        }
        $a = trim($a);
        $b = trim($b);
        return self::$collator ? (int)self::$collator->compare($a, $b) : strnatcasecmp($a, $b);
    }

    /**
     * Sortiert eine Zuordnung Code => Bezeichnung (Schlüssel bleiben erhalten).
     * @param array<array-key,string> $options
     * @return array<array-key,string>
     */
    public static function sortMap(array $options): array
    {
        uksort($options, static fn($left, $right): int => self::compare((string)$options[$left], (string)$options[$right]) ?: strcmp((string)$left, (string)$right));
        return $options;
    }

    /**
     * Sortiert Datensätze nach ihrer sichtbaren Bezeichnung. Ohne $label wird name, sonst label, sonst code verwendet.
     * Listen bleiben Listen, assoziative Schlüssel bleiben erhalten.
     * @param array<array-key,array<string,mixed>> $rows
     * @param (callable(array<string,mixed>):string)|null $label
     * @return array<array-key,array<string,mixed>>
     */
    public static function sortRows(array $rows, ?callable $label = null): array
    {
        $label ??= static fn(array $row): string => (string)($row['name'] ?? $row['label'] ?? $row['code'] ?? '');
        $isList = array_is_list($rows);
        $labels = [];
        foreach ($rows as $key => $row) { $labels[$key] = is_array($row) ? $label($row) : (string)$row; }
        uksort($rows, static fn($left, $right): int => self::compare($labels[$left], $labels[$right])
            ?: strcmp((string)(is_array($rows[$left]) ? ($rows[$left]['code'] ?? $left) : $left), (string)(is_array($rows[$right]) ? ($rows[$right]['code'] ?? $right) : $right)));
        return $isList ? array_values($rows) : $rows;
    }
}
