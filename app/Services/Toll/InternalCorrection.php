<?php
declare(strict_types=1);
namespace App\Services\Toll;

use InvalidArgumentException;

/** Internal costing only. Never modifies an official tariff or another country's toll. */
final class InternalCorrection
{
    public static function parseEuro(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^(\d{1,9})(?:[.,](\d{1,2}))?$/D', trim($value), $m)) {
            throw new InvalidArgumentException('Bitte einen Betrag ab 0 mit höchstens zwei Nachkommastellen eingeben (maximal 999.999.999,99 €).');
        }
        return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
    }

    public static function euro(int $cents): string
    {
        if ($cents < 0) throw new InvalidArgumentException('Negativer Betrag.');
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    /** Pass the summed official NL toll once per calculation, after EUR cent rounding. */
    public static function netherlands(int $officialCents, int $configuredCents): array
    {
        if ($officialCents < 0 || $configuredCents < 0) throw new InvalidArgumentException('Negative Maut oder Korrektur.');
        $applied = min($officialCents, $configuredCents);
        return ['currency'=>'EUR', 'official_cents'=>$officialCents, 'configured_correction_cents'=>$configuredCents,
            'internal_correction_cents'=>-$applied, 'internal_total_cents'=>$officialCents-$applied];
    }
}
