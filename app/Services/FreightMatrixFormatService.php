<?php
declare(strict_types=1);

namespace App\Services;

/** Formats offer-owned dimensions and matrix basis data without database access. */
final class FreightMatrixFormatService
{
    /** Nutzerauftrag 25.11.2026: Freitext-Zusatz hinter der Palettenhöhe, z. B. „(maximal)“. */
    public const PALLET_HEIGHT_NOTE_KEY = 'freight_matrix_basis_pallet_height_note';
    public const PALLET_HEIGHT_NOTE_DEFAULT = '(maximal)';
    public const PALLET_HEIGHT_NOTE_MAX_LENGTH = 100;

    /** Bereinigter Zusatz für die Speicherung (einzeilig, begrenzt). */
    public static function palletHeightNote(mixed $value): string {
        if (!is_scalar($value)) { return ''; }
        $note = trim((string)preg_replace('/\s+/u', ' ', (string)$value));
        return mb_substr($note, 0, self::PALLET_HEIGHT_NOTE_MAX_LENGTH);
    }

    /** Formularwert: gespeicherter Zusatz (auch bewusst leer) oder – ohne gespeicherten Wert (fehlt/null) – die Vorbelegung. */
    public static function palletHeightNoteFormValue(array $blockData): string {
        return isset($blockData[self::PALLET_HEIGHT_NOTE_KEY])
            ? self::palletHeightNote($blockData[self::PALLET_HEIGHT_NOTE_KEY])
            : self::PALLET_HEIGHT_NOTE_DEFAULT;
    }

    /** PDF-Anzeige „200 cm (maximal)“; ohne gespeicherten Zusatz bleibt die bisherige Ausgabe. */
    public static function basisPalletHeightLabel(array $blockData): string {
        $height = self::palletHeightLabel($blockData['freight_matrix_basis_pallet_height_cm'] ?? '');
        if ($height === '') { return ''; }
        $note = self::palletHeightNote($blockData[self::PALLET_HEIGHT_NOTE_KEY] ?? '');
        return $note !== '' ? $height.' '.$note : $height;
    }

    public static function palletHeightLabel(mixed $value): string {
        $raw = trim((string)$value);
        if ($raw === '') { return ''; }
        $normalized = str_replace(',', '.', $raw);
        if (!is_numeric($normalized)) { return $raw; }
        $num = (float)$normalized;
        if ($num <= 0) { return ''; }
        $display = number_format($num, (abs($num - round($num)) < 0.005 ? 0 : 2), ',', '.');
        return $display . ' cm';
    }

    public static function palletDimensionsLabel(mixed $lengthValue, mixed $widthValue): string {
        $format = static function(mixed $value): string {
            $raw = trim((string)$value);
            if ($raw === '') { return ''; }
            $normalized = str_replace(',', '.', $raw);
            if (!is_numeric($normalized) || (float)$normalized <= 0) { return ''; }
            $num = (float)$normalized;
            return number_format($num, abs($num - round($num)) < 0.005 ? 0 : 2, ',', '.');
        };
        $length = $format($lengthValue);
        $width = $format($widthValue);
        if ($length === '' && $width === '') { return ''; }
        if ($length !== '' && $width !== '') { return $length.' × '.$width.' cm'; }
        return ($length !== '' ? 'Länge '.$length : 'Breite '.$width).' cm';
    }

    public static function stackableLabel(mixed $value): string {
        $raw = strtolower(trim((string)$value));
        if ($raw === '') { return ''; }
        if (in_array($raw, ['1','yes','ja','true','y'], true)) { return 'ja'; }
        if (in_array($raw, ['0','no','nein','false','n'], true)) { return 'nein'; }
        return trim((string)$value);
    }

    public static function basisWeightLabel(array $blockData): string {
        $from = trim((string)($blockData['freight_matrix_basis_weight_from'] ?? ''));
        $to = trim((string)($blockData['freight_matrix_basis_weight_to'] ?? ''));
        if ($from === '' && $to === '') { return ''; }
        $fmt = static function(string $value): string {
            $normalized = str_replace(',', '.', trim($value));
            if ($normalized === '' || !is_numeric($normalized)) { return trim($value); }
            $num = (float)$normalized;
            return number_format($num, abs($num - round($num)) < 0.005 ? 0 : 2, ',', '.');
        };
        return ($from !== '' ? $fmt($from) : '0').'–'.($to !== '' ? $fmt($to) : '').' kg';
    }

    public static function basisMeta(array $blockData, array $group = [], bool $includePalletFallback = true): array {
        $meta = [];
        $pallet = trim((string)($blockData['freight_matrix_basis_pallet_type_name'] ?? ''));
        if ($includePalletFallback && $pallet === '') { $pallet = trim((string)($group['pallet'] ?? '')); }
        $weight = self::basisWeightLabel($blockData);
        $dimensions = self::palletDimensionsLabel(
            $blockData['freight_matrix_basis_pallet_length_cm'] ?? '',
            $blockData['freight_matrix_basis_pallet_width_cm'] ?? ''
        );
        $height = self::basisPalletHeightLabel($blockData);
        $stackable = self::stackableLabel($blockData['freight_matrix_basis_stackable'] ?? '');
        if ($pallet !== '') { $meta[] = 'Lademittel: '.$pallet; }
        // Gewicht, Abmessungen und Höhe nur aus angebotsspezifischen Matrix-Grunddaten.
        if ($weight !== '') { $meta[] = 'Gewicht: '.$weight; }
        if ($dimensions !== '') { $meta[] = 'Abmessungen: '.$dimensions; }
        if ($height !== '') { $meta[] = 'Palettenhöhe: '.$height; }
        if ($stackable !== '') { $meta[] = 'Stapelbar: '.ucfirst($stackable); }
        return $meta;
    }

    public static function generatedZoneModelName(string $originLabel, string $destinationLabel, int $zoneCount = 0): string {
        $origin = trim($originLabel) !== '' ? trim($originLabel) : 'Absenderbereich';
        $dest = trim($destinationLabel) !== '' ? trim($destinationLabel) : 'Empfängerbereich';
        $suffix = $zoneCount > 0 ? ' · '.$zoneCount.' Zonen' : '';
        return $origin.' → '.$dest.$suffix;
    }

    public static function generatedMatrixName(array $set, array $basis = [], int $zoneCount = 0): string {
        $country = strtoupper(trim((string)($basis['country_code'] ?? $set['country_code'] ?? '')));
        $origin = trim((string)($basis['origin_label'] ?? $set['origin_label'] ?? ''));
        $dest = trim((string)($basis['destination_label'] ?? $set['country_scope'] ?? $set['zone_model_sender_location'] ?? $country));
        if ($origin === '') { $origin = $country !== '' ? $country : 'Absender'; }
        if ($dest === '') { $dest = $country !== '' ? $country : 'Empfänger'; }
        $unit = trim((string)($basis['load_unit_name'] ?? $basis['pallet_type_name'] ?? $set['pallet_type_name'] ?? $set['loading_equipment_name'] ?? $set['tariff_basis'] ?? ''));
        $wf = trim((string)($basis['weight_from'] ?? $set['max_weight_from_kg'] ?? ''));
        $wt = trim((string)($basis['weight_to'] ?? $set['max_weight_to_kg'] ?? $set['max_weight_kg'] ?? ''));
        $height = trim((string)($basis['height_cm'] ?? $set['pallet_height_cm'] ?? ''));
        $stack = strtolower(trim((string)($basis['stackable'] ?? $set['stackable'] ?? $set['is_stackable'] ?? '')));
        if (in_array($stack, ['1','true','yes','ja'], true)) { $stack = 'stapelbar'; }
        elseif (in_array($stack, ['0','false','no','nein'], true)) { $stack = 'nicht stapelbar'; }
        else { $stack = ''; }
        $parts = [FreightMatrixPalletToll::isMatrix($set) ? $origin.' → '.$dest.' · Fracht / Maut' : (($set['tariff_basis'] ?? '') === 'IBC_DESTINATIONS'
            ? $origin.' → '.$dest.($zoneCount > 0 ? ' · '.$zoneCount.' Orte' : '')
            : self::generatedZoneModelName($origin, $dest, $zoneCount))];
        if ($unit !== '') { $parts[] = $unit; }
        if ($wf !== '' || $wt !== '') { $parts[] = trim(($wf !== '' ? $wf : '0').'–'.($wt !== '' ? $wt : 'offen').' kg'); }
        if ($height !== '') { $parts[] = 'Höhe '.$height.' cm'; }
        if ($stack !== '') { $parts[] = $stack; }
        return implode(' · ', array_filter($parts, static fn($v) => trim((string)$v) !== ''));
    }
}
