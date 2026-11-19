<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Nutzerauftrag 11.11.2026, Preiserhöhung Paket 2: Beträge in Textzellen erkennen und erhöhen.
 * Erkannt: „€ 122,22“, „EUR 122,22“, „122,22 €“, „122,22 EUR“, „31,20 Pauschal €“, Kurzformen „€ 65,-“ / „€ 1.000,--“.
 * Grenzwerte bleiben unverändert: Beträge nach „bis/über/ab/von/unter“, Bereichsanfänge („€ 0,-- bis …“) und Beträge in
 * Warenwert-/Versicherungssummenspalten (sofern nicht ausdrücklich „pro …“/„je …“ davorsteht).
 * Ergebnis immer mit Cent; Währungszeichen und seine Position bleiben wie im Text. Zahlen ohne €/EUR werden nie verändert.
 */
final class OfferPriceIncreaseText
{
    private const NUM = '(?<![\d.,])(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,(?:\d{1,2}|-{1,2}))?(?![\d])';

    /** Spaltenkopf einer Grenzwertspalte (Warenwert, Versicherungssumme, „… bis EUR“). */
    public static function thresholdHeader(string $header): bool
    {
        return (bool)preg_match('/warenwert|versicherungssumme|\b(bis|ab|von|über)\b/iu', $header);
    }

    /**
     * @return array{segments: list<array{text:string,changed:bool}>, changed:int, thresholds:int}
     */
    public static function increaseCell(string $cell, int $bp, bool $thresholdColumn = false): array
    {
        $pattern = '/(?:(?<=^|[^\p{L}])(?:€|EUR)\s?(?<a>'.self::NUM.')(?:\s*(?:Pauschal\s+)?(?:€|EUR)(?![\p{L}]))?)'
            .'|(?:(?<b>'.self::NUM.')\s?(?:Pauschal\s+)?(?:€|EUR)(?![\p{L}]))/u';
        if (!preg_match_all($pattern, $cell, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return ['segments' => [['text' => $cell, 'changed' => false]], 'changed' => 0, 'thresholds' => 0];
        }
        $segments = [];
        $position = 0;
        $changed = 0;
        $thresholds = 0;
        foreach ($matches as $match) {
            $group = isset($match['a']) && $match['a'][1] >= 0 && $match['a'][0] !== '' ? 'a' : 'b';
            [$number, $offset] = $match[$group];
            $before = substr($cell, 0, $match[0][1]);
            $after = substr($cell, $match[0][1] + strlen($match[0][0]));
            if (self::isThreshold($before, $after, $thresholdColumn)) {
                $thresholds++;
                continue;
            }
            $new = OfferPriceIncreasePlan::increase(self::decimal($number), $bp);
            if ($new === null) {
                continue;
            }
            $segments[] = ['text' => substr($cell, $position, $offset - $position), 'changed' => false];
            $segments[] = ['text' => self::german($new), 'changed' => true];
            $position = $offset + strlen($number);
            $changed++;
        }
        $segments[] = ['text' => substr($cell, $position), 'changed' => false];
        return ['segments' => array_values(array_filter($segments, static fn(array $s): bool => $s['text'] !== '')), 'changed' => $changed, 'thresholds' => $thresholds];
    }

    public static function text(array $result): string
    {
        return implode('', array_column($result['segments'], 'text'));
    }

    private static function isThreshold(string $before, string $after, bool $thresholdColumn): bool
    {
        $before = rtrim($before);
        if (preg_match('/(?:^|[^\p{L}])(bis|über|ueber|ab|von|unter)$/iu', $before)) {
            return true;
        }
        if (preg_match('/^\s*(bis\b|[-–]\s*(?:€|EUR|\d))/iu', $after)) {
            return true;
        }
        if (preg_match('/(?:^|[^\p{L}])(pro|je)(\s+[\p{L}.]+)?$/iu', $before)) {
            return false;
        }
        return $thresholdColumn;
    }

    /** „1.000,--“ → „1000.00“, „65,-“ → „65.00“, „4,16“ → „4.16“. */
    private static function decimal(string $number): string
    {
        $number = str_replace('.', '', $number);
        [$int, $dec] = array_pad(explode(',', $number, 2), 2, '');
        $dec = trim($dec, '-');
        return $int.'.'.str_pad($dec, 2, '0');
    }

    private static function german(string $decimal): string
    {
        [$int, $dec] = explode('.', $decimal);
        return number_format((int)$int, 0, ',', '.').','.$dec;
    }
}
