<?php
declare(strict_types=1);
namespace App\Services;

/** Deterministic catalog assignment for explicit loading-meter quantities in mail text. */
final class OfferLoadingUnitRecognitionService
{
    private const AMOUNT = '/(?<![\p{L}\p{N}.,])([0-9]+(?:[.,][0-9]+)?)\s*(?:ldm\.?|lademetern?)(?!\p{L})/iu';
    private const OTHER_QUANTITY = '/\d+\s*(?:[x×*]|stk\.?|stück|pal\.?|paletten?|eu\s*pal|europaletten?|ewp|einwegpaletten?|bund|bünde|kolli|stellpl[aä]tz[e]?)(?!\p{L})/iu';

    public static function lademeterCodes(array $catalog): array
    {
        $codes = [];
        foreach ($catalog as $code=>$label) {
            if (preg_match('/^(?:ldm|lademeter)$/iu', trim((string)$code))
                || preg_match('/^(?:ldm\.?|lademetern?)(?:$|[\s(·])/iu', trim((string)$label))) {
                $codes[] = (string)$code;
            }
        }
        return $codes;
    }

    public static function assign(array $row, string $mailText, array $catalog, bool $onlyRow): array
    {
        $text = self::normalize($mailText);
        $source = self::normalize((string)($row['source'] ?? ''));
        // Do not infer a type from the AI's code/description: evidence must come from the actual mail.
        if ($source !== '') {
            $lines = array_values(array_filter(array_map(self::normalize(...), preg_split('/\R/u', $mailText) ?: []),
                static fn(string $line): bool => str_contains($line, $source)));
            // Include the surrounding line, so a shortened source cannot strip a negation or pallet quantity.
            $source = count($lines) === 1 ? $lines[0] : '';
        }
        if ($source === '' || !str_contains($text, $source) || !self::unambiguous($source)) {
            if (!$onlyRow || !self::unambiguous($text)) { return $row; }
            $source = $text;
        }
        $codes = self::lademeterCodes($catalog);
        if (count($codes) === 1) {
            $row['loading_unit_code'] = $codes[0];
            return $row;
        }
        // Never retain a pallet type when the source explicitly states loading meters.
        $row['loading_unit_code'] = '';
        $row['warning'] = trim(($row['warning'] ?? '').' '.(count($codes) === 0
            ? 'Lademeter (ldm) erkannt, aber keine aktive Lademittelart Lademeter vorhanden. Bitte unter Einstellungen → Lademittel ergänzen oder aktivieren.'
            : 'Lademeter (ldm) erkannt, aber mehrere passende Lademittelarten vorhanden. Bitte die richtige Art auswählen.'));
        if (!preg_match('/\b(?:ldm|lademetern?)\b/iu', (string)($row['description'] ?? ''))) {
            preg_match(self::AMOUNT, $source, $match);
            $row['description'] = trim(($row['description'] ?? '').' '.$match[1].' Lademeter');
        }
        return $row;
    }

    private static function unambiguous(string $text): bool
    {
        // Totals, alternatives and mixed pallet/loading-meter descriptions need manual/AI disambiguation.
        return preg_match_all(self::AMOUNT, $text) === 1
            && !preg_match(self::OTHER_QUANTITY, $text)
            && !preg_match('/\b(?:oder|alternativ|statt|nicht|keine?|max(?:imal)?|bis\s+zu)\b/iu', $text);
    }

    private static function normalize(string $text): string
    {
        return trim(preg_replace('/[\s\x{00a0}\x{202f}]+/u', ' ', $text) ?? $text);
    }
}
