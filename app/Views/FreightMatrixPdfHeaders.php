<?php
declare(strict_types=1);
namespace App\Views;

/** Presentation only: never modifies stored zone labels or tariffs. */
final class FreightMatrixPdfHeaders
{
    public static function rowLabel(string $label, ?array $weightHeaders): string
    {
        return ($weightHeaders ? str_repeat("\n", substr_count(reset($weightHeaders), "\n")) : '').$label;
    }

    /** @return array<int|string,string>|null Null keeps non-weight matrices unchanged. */
    public static function weightColumns(array $zones): ?array
    {
        if (!$zones) return null;
        $columns = [];
        $hasCollection = false;
        foreach ($zones as $key => $zone) {
            $label = trim((string)($zone['label'] ?? ''));
            if (!preg_match('/^(?:Zone\s+)?(?:(Rückholer)\s*(?:·\s*)?)?(?:Zone\s+)?bis\s+(\d+(?:[,.]\d+)?)\s*kg$/iuD', $label, $match)) return null;
            $collection = ($match[1] ?? '') !== '';
            $columns[$key] = [$collection, $match[2].' kg'];
            $hasCollection = $hasCollection || $collection;
        }
        $headers = [];
        foreach ($columns as $key => [$collection, $weight]) {
            $headers[$key] = ($hasCollection ? ($collection ? 'Rückholer' : '')."\n" : '')."Zone bis\n".$weight;
        }
        return $headers;
    }
}
