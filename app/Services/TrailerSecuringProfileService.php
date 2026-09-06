<?php
declare(strict_types=1);
namespace App\Services;

use InvalidArgumentException;

/** User-supplied, vehicle-specific limits; no invented axle or body ratings. */
final class TrailerSecuringProfileService
{
    public static function normalize(array $raw, float $length): array
    {
        if (isset($raw['load_limits']) && is_string($raw['load_limits'])) {
            $raw['load_limits'] = \editorjs_plain_text($raw['load_limits']);
        }
        $profile = [
            'body_code' => TrailerInputService::text($raw['body_code'] ?? 'unknown', 'Aufbauklasse', 10),
            'body_certificate' => TrailerInputService::text($raw['body_certificate'] ?? '', 'Aufbaunachweis', 300, false),
            'load_plan_ref' => TrailerInputService::text($raw['load_plan_ref'] ?? '', 'Lastverteilungsreferenz', 300, false),
            'load_limits' => TrailerInputService::text($raw['load_limits'] ?? '', 'Lastverteilungsgrenzen', 5000, false),
        ];
        if (!in_array($profile['body_code'], ['unknown','L','XL'], true)) { throw new InvalidArgumentException('Ungültige Aufbauklasse.'); }
        self::limits($profile, $length);
        return $profile;
    }

    public static function limits(array $profile, float $length): array
    {
        if (trim($profile['load_limits'] ?? '') === '') { return []; }
        $lines = array_values(array_filter(preg_split('/\R/', trim($profile['load_limits'])), static fn(string $line): bool => trim($line) !== ''));
        if (count($lines) > 30) { throw new InvalidArgumentException('Maximal 30 Lastbereiche erfassen.'); }
        $limits = [];
        foreach ($lines as $lineIndex => $line) {
            $parts = explode(';', $line);
            if (count($parts) !== 4) { throw new InvalidArgumentException('Lastbereich: kg von; kg bis; Schwerpunkt cm von; Schwerpunkt cm bis.'); }
            $labels = ['Gewicht von (kg)', 'Gewicht bis (kg)', 'Schwerpunkt von (cm)', 'Schwerpunkt bis (cm)'];
            $values = [];
            foreach ($parts as $column => $part) {
                $values[] = self::rangeNumber($part, 'Lastbereich '.($lineIndex + 1).' · '.$labels[$column]);
            }
            [$from,$to,$min,$max] = $values;
            if ($from >= $to || $min > $max || $max > $length) { throw new InvalidArgumentException('Ungültiger Last- oder Schwerpunktbereich.'); }
            $limits[] = compact('from','to','min','max');
        }
        usort($limits, static fn(array $a,array $b): int => $a['from'] <=> $b['from']);
        foreach ($limits as $i=>$limit) {
            if ($i > 0 && $limit['from'] < $limits[$i-1]['to']) { throw new InvalidArgumentException('Lastbereiche dürfen sich nicht überlappen.'); }
        }
        return $limits;
    }

    private static function rangeNumber(string $raw, string $label): float
    {
        // Accept German/Austrian grouping without silently stripping malformed separators.
        $text = trim(str_replace(["\u{00A0}", "\u{202F}"], ' ', $raw));
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/D', $text)) {
            $text = str_replace('.', '', $text);
        } elseif (preg_match('/^\d{1,3}(?: \d{3})+(?:[,.]\d{1,2})?$/D', $text)) {
            $text = str_replace(' ', '', $text);
        }
        return TrailerInputService::number($text, $label, 0, 100000);
    }

    public static function permittedRange(array $vehicle, float $mass): ?array
    {
        $matching = array_values(array_filter(self::limits($vehicle,$vehicle['length_cm']), static fn(array $row): bool => $mass >= $row['from'] && $mass <= $row['to']));
        if (!$matching) { return null; }
        // At a shared band boundary both supplied limits must be satisfied.
        return ['min'=>max(array_column($matching,'min')), 'max'=>min(array_column($matching,'max'))];
    }
}
