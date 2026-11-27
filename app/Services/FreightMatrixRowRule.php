<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Gemeinsame Zeilenregel für den Frachtmatriximport (Nutzerentscheidungen 09.11.2026,
 * _docs/frachtmatrix-import-vereinheitlichung-konzept.md, 3.2):
 *
 *   N [Einheit]          Menge
 *   bis N [Einheit]      Obergrenze
 *   ab N [Einheit]       ab Menge
 *   … je <Lademittel>    Preis je Lademittel (Nutzerentscheidung 26.11.2026, Frachttabellen-Generator)
 *   Komplett(ladung)     Komplettladung
 *   je weitere 100 kg    Zuschlag je weitere 100 kg
 *
 * Die Bedeutung von „kg“ und einer fehlenden Einheit hängt von der Preisbasis ab und
 * wird vom Aufrufer entschieden. LDM ist ein normales Lademittel (E3). Kein Lademittel
 * sind nur Gewicht, Länge, Volumen und Währung.
 */
final class FreightMatrixRowRule
{
    public const PALLET_UNIT = '/^(?:Pal\.?|Palette[n]?|Eup\.?|Europalette[n]?)$/iu';
    public const LDM_UNIT = '/^(?:ldm\.?|Lademeter[n]?)$/iu';
    public const NOT_A_UNIT = '/^(?:t|to|tonnen?|cbm|m³|m3|m|€|eur|euro)\.?$/iu';

    /**
     * @return array{kind:string,prefix:string,value:?float,unit:string,unit_kind:string,subject:string,per_unit:bool}|string
     *         Ergebnis oder deutsche Fehlermeldung. kind: quantity|full_load|additional_100kg;
     *         unit_kind: none|pallet|ldm|kg|other; subject: Lademitteltext vor einer Gewichtsangabe („EWP - 100 kg“).
     */
    public static function parse(string $label): array|string
    {
        $text = trim(preg_replace('/\s+/u', ' ', str_replace(["\xc2\xa0", "\xe2\x80\xaf"], ' ', $label)) ?? $label);
        if ($text === '') { return 'Die Zeilenbezeichnung ist leer.'; }
        if (preg_match('/^Komplett(?:ladung)?$/iuD', $text)) {
            return ['kind'=>'full_load', 'prefix'=>'', 'value'=>null, 'unit'=>'', 'unit_kind'=>'none', 'subject'=>'', 'per_unit'=>false];
        }
        if (preg_match('/^(?:je|pro)\s+weitere(?:\s+angefangene)?\s+100\s*kg\.?$/iuD', $text)) {
            return ['kind'=>'additional_100kg', 'prefix'=>'', 'value'=>100.0, 'unit'=>'kg', 'unit_kind'=>'kg', 'subject'=>'', 'per_unit'=>false];
        }
        // Lademittel mit Gewichtsgrenze: „EWP - 100 kg“, „1/2 Pal. 100 kg“, „Einwegpalette – bis 300 kg“.
        if (preg_match('/^(\p{L}[\p{L}\p{N}.\/ ]*?)\s*(?:[-–—]\s*)?(?:(bis)\s+)?(\d+(?:[,.]\d{1,3})?)\s*kg\.?$/iuD', $text, $m)
            && !preg_match('/^(?:bis|ab)$/iu', trim($m[1]))) {
            return ['kind'=>'quantity', 'prefix'=>mb_strtolower($m[2] ?? ''), 'value'=>self::number($m[3]), 'unit'=>'kg', 'unit_kind'=>'kg', 'subject'=>trim($m[1]), 'per_unit'=>false];
        }
        if (preg_match('/^(\d+\/\d+)\s+(\p{L}.*?)\s+(?:(bis)\s+)?(\d+(?:[,.]\d{1,3})?)\s*kg\.?$/iuD', $text, $m)) {
            return ['kind'=>'quantity', 'prefix'=>mb_strtolower($m[3] ?? ''), 'value'=>self::number($m[4]), 'unit'=>'kg', 'unit_kind'=>'kg', 'subject'=>$m[1].' '.$m[2], 'per_unit'=>false];
        }
        // Zusatz „je <Lademittel>“ (Nutzerentscheidung 26.11.2026): Preis je Lademittel; gleiches Lademittel wie die Zeile.
        $perUnit = false;
        if (preg_match('/^((?:(?:bis|ab)\s+)?\d+(?:[,.]\d{1,3})?(?:\s*\p{L}[\p{L}\p{N}.\-\/ ]{0,39}?)?)\s+je\s+(\p{L}[\p{L}\p{N}.\-\/ ]{0,39})$/iuD', $text, $je)) {
            $text = trim($je[1]);
            $perUnit = true;
            $perUnitText = trim($je[2]);
        }
        if (!preg_match('/^(?:(bis|ab)\s+)?(\d+(?:[,.]\d{1,3})?)(?:\s*(\p{L}[\p{L}\p{N}.\-\/ ]{0,39}))?$/iuD', $text, $m)) {
            return 'Die Zeilenbezeichnung „'.$text.'“ entspricht nicht der Zeilenregel (z. B. „3 Pal.“, „bis 3 Pal.“, „ab 6 IBC“, „bis 30 kg“, „0,5 LDM“, „Komplett“).';
        }
        $unit = trim($m[3] ?? '');
        if ($unit !== '' && preg_match(self::NOT_A_UNIT, $unit)) {
            return '„'.$unit.'“ in „'.$text.'“ ist kein Lademittel. Gewicht, Länge, Volumen und Währung sind keine Lademittel.';
        }
        $unitKind = match (true) {
            $unit === '' => 'none',
            preg_match('/^kg\.?$/iu', $unit) === 1 => 'kg',
            preg_match(self::LDM_UNIT, $unit) === 1 => 'ldm',
            preg_match(self::PALLET_UNIT, $unit) === 1 => 'pallet',
            default => 'other',
        };
        if ($perUnit) {
            if (in_array($unitKind, ['kg', 'ldm'], true) || preg_match(self::NOT_A_UNIT, $perUnitText) || preg_match('/^kg\.?$/iu', $perUnitText)) {
                return '„je '.$perUnitText.'“ in „'.$label.'“ ist nur bei Lademittel-Mengen zulässig (nicht bei Gewicht oder Lademetern).';
            }
            if ($unit !== '' && mb_strtolower($unit) !== mb_strtolower($perUnitText) && !(preg_match(self::PALLET_UNIT, $unit) && preg_match(self::PALLET_UNIT, $perUnitText))) {
                return '„je '.$perUnitText.'“ passt nicht zum Lademittel „'.$unit.'“ in „'.$label.'“.';
            }
            if ($unit === '' && !preg_match('/^Lademittel$/iu', $perUnitText)) {
                $unit = $perUnitText;
                $unitKind = preg_match(self::PALLET_UNIT, $unit) ? 'pallet' : 'other';
            }
        }
        return ['kind'=>'quantity', 'prefix'=>mb_strtolower($m[1] ?? ''), 'value'=>self::number($m[2]), 'unit'=>$unit, 'unit_kind'=>$unitKind, 'subject'=>'', 'per_unit'=>$perUnit];
    }

    /** Dezimalzahl mit Komma oder Punkt; Tausenderpunkte sind in Zeilenbezeichnungen nicht vorgesehen. */
    private static function number(string $raw): float
    {
        return (float)str_replace(',', '.', $raw);
    }

    /** Anzeige ohne überflüssige Nachkommastellen, deutsches Dezimalkomma. */
    public static function format(float $value): string
    {
        return str_replace('.', ',', rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.'));
    }
}
