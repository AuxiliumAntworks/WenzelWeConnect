<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;

/** Pure, bounded presentation settings. No database or ambient tenant access. */
final class FreightMatrixPdfSpacingTiers
{
    public const KEY = 'pdf_freight_matrix_row_spacing_tiers';
    public const MAX_TIERS = 100;

    public static function decode(mixed $value): array
    {
        if (!is_string($value) || strlen($value) > 20000 || !str_starts_with(ltrim($value), '[')) {
            throw new InvalidArgumentException('Ungültige Frachtmatrix-Staffeln.');
        }
        try { $rows = json_decode($value, true, 8, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new InvalidArgumentException('Ungültige Frachtmatrix-Staffeln.'); }
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_TIERS) {
            throw new InvalidArgumentException('Maximal '.self::MAX_TIERS.' Frachtmatrix-Staffeln sind zulässig.');
        }
        return $rows;
    }

    /** Errors retain input order so the first visible invalid field can receive focus. */
    public static function errors(array $rows): array
    {
        $errors = []; $seen = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) { $errors[$index]['from_rows'] = 'Bitte eine gültige Staffel eingeben.'; continue; }
            $from = is_scalar($row['from_rows'] ?? null) ? trim((string)$row['from_rows']) : '';
            $padding = is_scalar($row['padding_mm'] ?? null) ? str_replace(',', '.', trim((string)$row['padding_mm'])) : '';
            if (!preg_match('/^[0-9]+$/D', $from) || (float)$from < 1 || (float)$from > 1000000) {
                $errors[$index]['from_rows'] = 'Bitte eine ganze Zeilenanzahl von 1 bis 1000000 eingeben.';
            } elseif (isset($seen[(int)$from])) {
                $errors[$index]['from_rows'] = 'Diese Zeilenanzahl ist bereits als Staffelgrenze vorhanden.';
            } else { $seen[(int)$from] = true; }
            if (!preg_match('/^(?:[0-9]+(?:\.[0-9]{1,2})?|\.[0-9]{1,2})$/D', $padding) || (float)$padding > 10) {
                $errors[$index]['padding_mm'] = 'Bitte einen Abstand von 0 bis 10 mm mit höchstens zwei Nachkommastellen eingeben.';
            }
        }
        return $errors;
    }

    /** Canonical ascending list; duplicate boundaries are rejected, never silently overwritten. */
    public static function parse(mixed $value): array
    {
        $rows = self::decode($value);
        $errors = self::errors($rows);
        if ($errors) throw new InvalidArgumentException('Frachtmatrix-Staffeln: '.reset($errors[array_key_first($errors)]));
        $rows = array_map(static fn(array $row): array => [
            'from_rows' => (int)$row['from_rows'],
            'padding_mm' => (float)str_replace(',', '.', (string)$row['padding_mm']),
        ], $rows);
        usort($rows, static fn(array $a, array $b): int => $a['from_rows'] <=> $b['from_rows']);
        return $rows;
    }

    public static function json(mixed $value): string
    {
        return json_encode(self::parse($value), JSON_THROW_ON_ERROR);
    }

    public static function initial(mixed $value, mixed $large, mixed $general): string
    {
        if ($value !== null && $value !== '') return self::json($value);
        $general = max(0.0, min(10.0, (float)str_replace(',', '.', (string)$general)));
        return json_encode([['from_rows' => 11, 'padding_mm' => min($general, FreightMatrixPdfSpacingService::normalize($large))]], JSON_THROW_ON_ERROR);
    }

    /** Exact chosen value for all data rows in this matrix; null keeps the general spacing. */
    public static function padding(array $tiers, int $rowCount): ?float
    {
        $value = null;
        foreach ($tiers as $tier) {
            if ($rowCount < $tier['from_rows']) break;
            $value = $tier['padding_mm'];
        }
        return $value;
    }
}
