<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/**
 * Erweiterte Relationsdaten des Intermodal-Bausteins (Nutzerauftrag 05.11.2026):
 * Variante Direkt/Neutral, Lademittel, Preisvarianten (Fixplatz × Zustand), vice versa,
 * ADR mit Zuschlag, Fixplätze je Werktag, enthaltene Leistungen, Ladungssicherung,
 * Besonderheiten und Regellaufzeit.
 *
 * Bestandsdaten (Trailer-Text, einzelner Positionspreis) werden nur beim Lesen abgebildet
 * und erst mit dem nächsten Speichern des Bausteins in die neue Struktur übernommen.
 */
final class IntermodalRelationData
{
    public const VARIANTS=['direct'=>'Direkt','neutral'=>'Neutral'];
    public const LOAD_STATES=['loaded'=>'beladen','empty'=>'unbeladen','na'=>'k. A.'];
    public const DAYS=['mon'=>'Mo','tue'=>'Di','wed'=>'Mi','thu'=>'Do','fri'=>'Fr'];
    public const SLOT_DIRECTIONS=['export'=>'Export','import'=>'Import'];
    public const ADR_UNITS=['percent'=>'%','eur_per_unit'=>'€ je Lademittel'];
    public const ADR_DISPLAYS=['surcharge'=>'Zuschlagsbetrag je Preis','total'=>'Endpreis inkl. ADR'];
    public const MAX_PRICES=12;
    public const MAX_SERVICES=30;
    public const MAX_RICH_TEXT=50000;

    public static function variant(array $data): string
    {
        return ($data['variant'] ?? '')==='neutral' ? 'neutral' : 'direct';
    }

    public static function variantFromPost(array $post, array $data): string
    {
        $raw=$post['intermodal_variant'] ?? null;
        if (!is_string($raw)) { return self::variant($data); }
        return $raw==='neutral' ? 'neutral' : 'direct';
    }

    /** Neue Felder einer Relation aus dem Formular; ungültige Strukturen werden verworfen. */
    public static function fromPost(array $row): array
    {
        $text=static fn(mixed $value,int $max): string => is_scalar($value) ? mb_substr(trim((string)$value),0,$max) : '';
        $relation=[
            'load_equipment_code'=>strtoupper($text($row['load_equipment_code'] ?? '',80)),
            'transit_time'=>$text($row['transit_time'] ?? '',200),
            'vice_versa'=>self::flag($row['vice_versa'] ?? '0'),
            'adr_text'=>$text($row['adr_text'] ?? '',500),
            'adr_surcharge'=>$text($row['adr_surcharge'] ?? '',40),
            'adr_unit'=>isset(self::ADR_UNITS[$row['adr_unit'] ?? '']) ? (string)$row['adr_unit'] : 'percent',
            'adr_display'=>isset(self::ADR_DISPLAYS[$row['adr_display'] ?? '']) ? (string)$row['adr_display'] : 'surcharge',
            'load_securing'=>$text($row['load_securing'] ?? '',self::MAX_RICH_TEXT),
            'special_notes'=>$text($row['special_notes'] ?? '',self::MAX_RICH_TEXT),
            'prices'=>[],
            'fixed_slots'=>[],
            'included_services'=>[],
        ];
        // Vor der Umstellung geöffnete Formulare senden nur den bisherigen Positionspreis.
        $rawPrices=$row['prices'] ?? null;
        if (!is_array($rawPrices) && $text($row['price'] ?? '',40)!=='') { $rawPrices=[['fixed_slot'=>'0','load_state'=>'na','price'=>$row['price']]]; }
        foreach (array_slice(is_array($rawPrices)?array_values($rawPrices):[],0,self::MAX_PRICES+1) as $price) {
            if (!is_array($price)) { continue; }
            $amount=$text($price['price'] ?? '',40);
            if ($amount==='') { continue; }
            $relation['prices'][]=[
                'fixed_slot'=>self::flag($price['fixed_slot'] ?? '0'),
                'load_state'=>isset(self::LOAD_STATES[$price['load_state'] ?? '']) ? (string)$price['load_state'] : 'na',
                'price'=>$amount,
            ];
        }
        $slots=is_array($row['fixed_slots'] ?? null) ? $row['fixed_slots'] : [];
        foreach (self::DAYS as $day=>$label) {
            foreach (self::SLOT_DIRECTIONS as $direction=>$directionLabel) {
                $relation['fixed_slots'][$day][$direction]=$text(is_array($slots[$day] ?? null) ? ($slots[$day][$direction] ?? '') : '',6);
            }
        }
        foreach (array_slice(is_array($row['included_services'] ?? null)?array_values($row['included_services']):[],0,self::MAX_SERVICES+1) as $service) {
            if (!is_array($service)) { continue; }
            $label=$text($service['text'] ?? '',300);
            if ($label==='') { continue; }
            $relation['included_services'][]=[
                'source_id'=>(string)max(0,(int)($service['source_id'] ?? 0)),
                'quantity'=>$text($service['quantity'] ?? '',20),
                'text'=>$label,
            ];
        }
        return $relation;
    }

    /** Darstellungsdaten einer gespeicherten Relation einschließlich Bestandsabbildung. */
    public static function view(array $relation): array
    {
        $prices=[];
        if (isset($relation['prices']) && is_array($relation['prices'])) {
            foreach ($relation['prices'] as $price) {
                if (!is_array($price) || trim((string)($price['price'] ?? ''))==='') { continue; }
                $prices[]=[
                    'fixed_slot'=>self::flag($price['fixed_slot'] ?? '0'),
                    'load_state'=>isset(self::LOAD_STATES[$price['load_state'] ?? '']) ? (string)$price['load_state'] : 'na',
                    'price'=>trim((string)$price['price']),
                ];
            }
        } elseif (trim((string)($relation['price'] ?? ''))!=='') {
            $prices[]=['fixed_slot'=>'0','load_state'=>'na','price'=>trim((string)$relation['price'])];
        }
        $slots=[];
        foreach (self::DAYS as $day=>$label) {
            foreach (self::SLOT_DIRECTIONS as $direction=>$directionLabel) {
                $slots[$day][$direction]=trim((string)($relation['fixed_slots'][$day][$direction] ?? ''));
            }
        }
        $services=[];
        foreach (is_array($relation['included_services'] ?? null) ? $relation['included_services'] : [] as $service) {
            if (!is_array($service) || trim((string)($service['text'] ?? ''))==='') { continue; }
            $services[]=['source_id'=>(string)($service['source_id'] ?? '0'),'quantity'=>trim((string)($service['quantity'] ?? '')),'text'=>trim((string)$service['text'])];
        }
        $code=strtoupper(trim((string)($relation['load_equipment_code'] ?? '')));
        $label=trim((string)($relation['load_equipment_label'] ?? ''));
        return [
            'load_equipment_code'=>$code,
            'load_equipment_label'=>$label!=='' ? $label : trim((string)($relation['trailer'] ?? '')),
            'legacy_trailer'=>$code==='' ? trim((string)($relation['trailer'] ?? '')) : '',
            'transit_time'=>trim((string)($relation['transit_time'] ?? '')),
            'vice_versa'=>self::flag($relation['vice_versa'] ?? '0'),
            'adr'=>self::flag($relation['adr'] ?? '0'),
            'adr_text'=>trim((string)($relation['adr_text'] ?? '')),
            'adr_surcharge'=>trim((string)($relation['adr_surcharge'] ?? '')),
            'adr_unit'=>isset(self::ADR_UNITS[$relation['adr_unit'] ?? '']) ? (string)$relation['adr_unit'] : 'percent',
            'adr_display'=>isset(self::ADR_DISPLAYS[$relation['adr_display'] ?? '']) ? (string)$relation['adr_display'] : 'surcharge',
            'load_securing'=>trim((string)($relation['load_securing'] ?? '')),
            'special_notes'=>trim((string)($relation['special_notes'] ?? '')),
            'prices'=>$prices,
            'fixed_slots'=>$slots,
            'included_services'=>$services,
        ];
    }

    /** Fachliche Prüfung beim Speichern; Meldungen nennen Relation und Feld. */
    public static function validate(array $relation, int $index): void
    {
        $prefix='Relation '.($index+1).': ';
        if (count($relation['prices'] ?? [])>self::MAX_PRICES) { throw new DomainException($prefix.'Höchstens '.self::MAX_PRICES.' Preise sind möglich.'); }
        if (count($relation['included_services'] ?? [])>self::MAX_SERVICES) { throw new DomainException($prefix.'Höchstens '.self::MAX_SERVICES.' enthaltene Leistungen sind möglich.'); }
        $seen=[];
        foreach ($relation['prices'] ?? [] as $price) {
            if (!self::isAmount((string)$price['price'])) { throw new DomainException($prefix.'Bitte einen gültigen Preis angeben (z. B. 1.250,00).'); }
            $key=$price['fixed_slot'].'|'.$price['load_state'];
            if (isset($seen[$key])) { throw new DomainException($prefix.'Jede Kombination aus Fixplatz und Zustand darf nur einmal vorkommen.'); }
            $seen[$key]=true;
        }
        if (($relation['adr'] ?? '0')==='1' && trim((string)($relation['adr_surcharge'] ?? ''))!=='') {
            $value=(string)$relation['adr_surcharge'];
            if (!self::isAmount($value) || OfferFreightSpotService::decimalFloat($value)<0) { throw new DomainException($prefix.'Bitte einen gültigen ADR-Zuschlag angeben.'); }
            if (($relation['adr_unit'] ?? '')==='percent' && OfferFreightSpotService::decimalFloat($value)>1000) { throw new DomainException($prefix.'Der ADR-Zuschlag in % ist zu hoch.'); }
        }
        foreach ($relation['fixed_slots'] ?? [] as $day=>$directions) {
            foreach ((array)$directions as $value) {
                if ($value!=='' && !preg_match('/^\d{1,3}$/D',(string)$value)) { throw new DomainException($prefix.'Fixplätze bitte als ganze Zahl (0 bis 999) je Werktag angeben.'); }
            }
        }
        foreach (['load_securing'=>'Ladungssicherung','special_notes'=>'Besonderheiten'] as $key=>$label) {
            $value=(string)($relation[$key] ?? '');
            if ($value!=='' && editorjs_is_json($value)) {
                $decoded=json_decode($value,true);
                if (!is_array($decoded) || !is_array($decoded['blocks'] ?? null)) { throw new DomainException($prefix.$label.' enthält ungültige Editor-Daten.'); }
            }
        }
    }

    public static function hasFixedSlotPrice(array $view): bool
    {
        foreach ($view['prices'] ?? [] as $price) { if (($price['fixed_slot'] ?? '0')==='1') { return true; } }
        return false;
    }

    public static function hasFixedSlotValues(array $view): bool
    {
        foreach ($view['fixed_slots'] ?? [] as $directions) {
            foreach ((array)$directions as $value) { if (trim((string)$value)!=='') { return true; } }
        }
        return false;
    }

    /** ADR-Zuschlag je Preisvariante; null, wenn kein berechenbarer Zuschlag vorliegt. */
    public static function adrAmount(array $view, float $price): ?float
    {
        if (($view['adr'] ?? '0')!=='1' || trim((string)($view['adr_surcharge'] ?? ''))==='') { return null; }
        $value=OfferFreightSpotService::decimalFloat((string)$view['adr_surcharge']);
        $amount=($view['adr_unit'] ?? 'percent')==='percent' ? $price*$value/100 : $value;
        return round($amount,2);
    }

    public static function adrSurchargeLabel(array $view): string
    {
        $value=trim((string)($view['adr_surcharge'] ?? ''));
        if ($value==='') { return ''; }
        $number=OfferFreightSpotService::decimalFloat($value);
        return ($view['adr_unit'] ?? 'percent')==='percent'
            ? rtrim(rtrim(number_format($number,2,',','.'),'0'),',').' %'
            : '€ '.number_format($number,2,',','.').' je Lademittel';
    }

    public static function priceLabel(array $price): string
    {
        return (($price['fixed_slot'] ?? '0')==='1' ? 'mit Fixplatz' : 'ohne Fixplatz').' · '.(self::LOAD_STATES[$price['load_state'] ?? 'na'] ?? 'k. A.');
    }

    public static function isAmount(string $value): bool
    {
        return (bool)preg_match('/^\s*(?:€|EUR)?\s*-?\d{1,3}(?:[.\s\x{00A0}]?\d{3})*(?:[,.]\d{1,2})?\s*(?:€|EUR)?\s*$/Du',$value);
    }

    private static function flag(mixed $value): string
    {
        return in_array($value,['1',1,true,'on','true'],true) ? '1' : '0';
    }
}
