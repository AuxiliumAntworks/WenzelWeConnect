<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/**
 * Nutzerentscheidung 09.11.2026: optionale Spalte „Hinweis“ rechts neben den
 * Zonenspalten. Der Hinweis gehört zur Preiszeile (eigenes Feld hint_text, nicht
 * „Info“), wird in den Angebotsstand übernommen und erscheint im Angebots-PDF als
 * letzte Spalte, nur wenn die Frachttabelle mindestens einen Hinweis enthält.
 */
final class FreightMatrixRowHint
{
    public const MAX_LENGTH = 500;
    public const MIGRATION = '491_freight_matrix_row_hints.sql';

    public static function isHeader(string $cell): bool
    {
        return preg_match('/^Hinweise?$/iuD', trim(preg_replace('/^\*\*(.*)\*\*$/u', '$1', $cell) ?? $cell)) === 1;
    }

    public static function clean(string $value): string
    {
        return mb_substr(ZoneModelService::cleanCell($value), 0, self::MAX_LENGTH);
    }

    /** Returns an error text for an invalid hint, otherwise null. */
    public static function error(string $value): ?string
    {
        $value = ZoneModelService::cleanCell($value);
        if (mb_strlen($value) > self::MAX_LENGTH) { return 'Hinweis ist länger als '.self::MAX_LENGTH.' Zeichen.'; }
        if (preg_match('/[<>\x00-\x1f\x7f]/u', $value)) { return 'Hinweis enthält unzulässige Zeichen (< >).'; }
        return null;
    }

    /**
     * Header cell handling: „Hinweis“ is accepted once, directly right of the last
     * zone column ($lastZoneColumn); nothing may follow it. Returns true when the
     * cell was consumed (as hint header or as an error).
     */
    public static function takeHeader(string $cell, int $column, ?int $lastZoneColumn, ?int &$hintColumn, array &$errors): bool
    {
        if ($hintColumn !== null) {
            $errors[] = 'Spalte '.($column + 1).': Nach der Spalte „Hinweis“ sind keine weiteren Spalten zulässig.';
            return true;
        }
        if (!self::isHeader($cell)) { return false; }
        if ($lastZoneColumn === null || $column !== $lastZoneColumn + 1) {
            $errors[] = 'Spalte '.($column + 1).': „Hinweis“ muss direkt rechts neben der letzten Zone stehen.';
            return true;
        }
        $hintColumn = $column;
        return true;
    }

    public static function fromCells(array $cells, ?int $hintColumn, int $lineNo, array &$errors): string
    {
        if ($hintColumn === null) { return ''; }
        $raw = (string)($cells[$hintColumn] ?? '');
        $error = self::error($raw);
        if ($error !== null) { $errors[] = 'Zeile '.$lineNo.': '.$error; }
        return self::clean($raw);
    }

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo, 'freight_tariff_price_rows', 'hint_text');
    }

    public static function snapshotReady(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo, 'offer_freight_matrix_rows', 'hint_text');
    }

    public static function hasHints(array $validation): bool
    {
        foreach ((array)($validation['rows'] ?? []) as $row) {
            if (trim((string)($row['hint'] ?? '')) !== '') { return true; }
        }
        return false;
    }

    /** Imports with hints need the migration; imports without hints keep working unchanged. */
    public static function assertImportable(PDO $pdo, array $validation): void
    {
        if (self::hasHints($validation) && !self::ready($pdo)) {
            throw new RuntimeException('Für die Spalte „Hinweis“ bitte zuerst Migration 491 (Matrix-Hinweise) ausführen.');
        }
    }
}
