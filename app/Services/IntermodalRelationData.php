<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

/**
 * Erweiterte Relationsdaten des Intermodal-Bausteins (Nutzerauftrag 05.11.2026):
 * Variante Direkt/Neutral, Lademittel, Preisvarianten (Gewicht × Fixplatz × Zustand × Lademitteltausch), vice versa,
 * ADR mit Zuschlag, Fixplätze je Werktag, enthaltene Leistungen, Ladungssicherung,
 * Besonderheiten und Regellaufzeit.
 *
 * Bestandsdaten (Trailer-Text, einzelner Positionspreis) werden nur beim Lesen abgebildet
 * und erst mit dem nächsten Speichern des Bausteins in die neue Struktur übernommen.
 */
final class IntermodalRelationData
{
    public const VARIANTS=['direct'=>'Direkt','neutral'=>'Neutral'];
    public const LOAD_STATES=['loaded'=>'load','empty'=>'empty','na'=>'k. A.'];
    /** Lademitteltausch je Preis (Nutzerauftrag 26.11.2026); Bestandspreise ohne Angabe gelten als „k. A.“. */
    public const PALLET_EXCHANGES=['na'=>'k. A.','with'=>'mit Lademitteltausch','without'=>'ohne Lademitteltausch'];
    public const DAYS=['mon'=>'Mo','tue'=>'Di','wed'=>'Mi','thu'=>'Do','fri'=>'Fr'];
    public const SLOT_DIRECTIONS=['export'=>'Export','import'=>'Import'];
    public const ADR_UNITS=['percent'=>'%','eur_per_unit'=>'€ je Lademittel'];
    public const ADR_DISPLAYS=['surcharge'=>'Zuschlagsbetrag je Preis','total'=>'Endpreis inkl. ADR'];
    /** Ausgabe im PDF je Baustein (Nutzerauftrag 26.11.2026): „Tabelle“ nur bei Direkt, Standard „Detail je Relation“. */
    public const PDF_LAYOUTS=['detail'=>'Detail je Relation','table'=>'Tabelle'];
    /**
     * Mengen je Preiszeile für die PDF-Tabelle, optionale ganze Zahlen (Nutzerauftrag 26.11.2026; zunächst je Relation,
     * seit Runde 6 je Preiszeile – gespeicherte Relationswerte gelten beim Lesen als Vorbelegung aller Preiszeilen).
     */
    public const SHIPMENT_FIELDS=['pallets_per_shipment'=>'Paletten pro Sendung','packages_per_shipment'=>'Packungen pro Sendung','planned_shipments'=>'Geplante Sendungen'];
    /** Empfänger je Preiszeile (Freitext, Nutzerentscheidung 26.11.2026), nur für die PDF-Tabelle. */
    public const RECIPIENT_FIELDS=['recipient_name'=>'Empfänger','recipient_zip'=>'PLZ','recipient_city'=>'Ort','recipient_country'=>'Land'];
    /**
     * Feste Seite je Relation in der PDF-Tabelle (Nutzerentscheidung 26.11.2026): „sender“ = Abholadresse als Zeile vor der
     * Tabelle, Spalte „Empfänger“; „recipient“ = Zustelladresse als Zeile unter der Tabelle, Spalte „Absender“;
     * „both“ = Abholadresse und darunter Zustelladresse vor der Tabelle, ohne Adressspalte (Nutzerentscheidungen 27.11.2026).
     */
    public const TABLE_FIXED_SIDES=['sender'=>'Absender','recipient'=>'Empfänger','both'=>'Beide'];
    public const MAX_PRICES=12;
    /** Gewicht je Preis als Freitext (Nutzerauftrag 10.11.2026), z. B. „bis 24 t“. */
    public const MAX_WEIGHT=60;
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

    public static function pdfLayout(array $data): string
    {
        return ($data['pdf_layout'] ?? '')==='table' ? 'table' : 'detail';
    }

    public static function pdfLayoutFromPost(array $post, array $data): string
    {
        $raw=$post['intermodal_pdf_layout'] ?? null;
        if (!is_string($raw)) { return self::pdfLayout($data); }
        return $raw==='table' ? 'table' : 'detail';
    }

    /** Tabelle nur bei Direkt; bei Neutral bleibt die gespeicherte Wahl erhalten, gedruckt wird Detail. */
    public static function usesPdfTable(array $data): bool
    {
        return self::variant($data)==='direct' && self::pdfLayout($data)==='table';
    }

    /** Neue Felder einer Relation aus dem Formular; ungültige Strukturen werden verworfen. */
    public static function fromPost(array $row): array
    {
        $text=static fn(mixed $value,int $max): string => is_scalar($value) ? mb_substr(trim((string)$value),0,$max) : '';
        $relation=[
            'load_equipment_code'=>strtoupper($text($row['load_equipment_code'] ?? '',80)),
            'transit_time'=>$text($row['transit_time'] ?? '',200),
            'vice_versa'=>self::flag($row['vice_versa'] ?? '0'),
            // Seitenumbruch je Relation wie im SPOT-Baustein (Nutzerentscheidung 10.11.2026); ohne Feld „Kein Umbruch“.
            'relation_page_break'=>OfferFreightSpotService::relationPageBreak($row['relation_page_break'] ?? null),
            // „Fixplatz im PDF“ je Relation (Nutzerauftrag 10.11.2026); vor der Umstellung geöffnete Formulare senden
            // das Feld nicht und behalten die bisherige Ausgabe mit Fixplatz.
            'pdf_fixed_slot'=>array_key_exists('pdf_fixed_slot',$row) ? self::flag($row['pdf_fixed_slot']) : '1',
            // „Lademitteltausch im PDF“ je Relation (Nutzerauftrag 26.11.2026), Standard ein; ältere Formulare senden das Feld nicht.
            'pdf_pallet_exchange'=>array_key_exists('pdf_pallet_exchange',$row) ? self::flag($row['pdf_pallet_exchange']) : '1',
            'table_fixed_side'=>self::fixedSide($row),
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
        // „Merkmale im PDF“ je Relation (Nutzerauftrag 10.11.2026); ohne Formularfeld bleibt die Einstellung offen
        // und folgt der Variante (Direkt ein, Neutral aus, siehe showsFeatures()).
        if (array_key_exists('pdf_features',$row)) { $relation['pdf_features']=self::flag($row['pdf_features']); }
        // Vor der Umstellung geöffnete Formulare senden nur den bisherigen Positionspreis.
        $rawPrices=$row['prices'] ?? null;
        if (!is_array($rawPrices) && $text($row['price'] ?? '',40)!=='') { $rawPrices=[['weight'=>'','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'na','price'=>$row['price']]]; }
        // Zwischenzeilen der PDF-Tabelle (Nutzerauftrag 26.11.2026): im Formular zwischen den Preisen, gespeichert als
        // Anzahl der Preise davor; die Preisliste selbst bleibt unverändert.
        $relation['table_separators']=[];
        foreach (array_slice(is_array($rawPrices)?array_values($rawPrices):[],0,self::MAX_PRICES*2+1) as $price) {
            if (!is_array($price)) { continue; }
            if (self::flag($price['separator'] ?? '0')==='1') { $relation['table_separators'][]=count($relation['prices']); continue; }
            $amount=$text($price['price'] ?? '',40);
            if ($amount==='') { continue; }
            $relation['prices'][]=[
                'weight'=>$text($price['weight'] ?? '',self::MAX_WEIGHT),
                'fixed_slot'=>self::flag($price['fixed_slot'] ?? '0'),
                'load_state'=>isset(self::LOAD_STATES[$price['load_state'] ?? '']) ? (string)$price['load_state'] : 'na',
                'pallet_exchange'=>self::palletExchange($price),
                'price'=>$amount,
            ]+self::priceExtrasFromPost($price,$row,$text);
        }
        $relation['table_separators']=self::separators($relation['table_separators'],count($relation['prices']));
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
                    'weight'=>is_scalar($price['weight'] ?? null) ? trim((string)$price['weight']) : '',
                    'fixed_slot'=>self::flag($price['fixed_slot'] ?? '0'),
                    'load_state'=>isset(self::LOAD_STATES[$price['load_state'] ?? '']) ? (string)$price['load_state'] : 'na',
                    'pallet_exchange'=>self::palletExchange($price),
                    'price'=>trim((string)$price['price']),
                ]+self::priceExtrasView($price,$relation);
            }
        } elseif (trim((string)($relation['price'] ?? ''))!=='') {
            $prices[]=['weight'=>'','fixed_slot'=>'0','load_state'=>'na','pallet_exchange'=>'na','price'=>trim((string)$relation['price'])]+self::priceExtrasView([],$relation);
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
            'relation_page_break'=>OfferFreightSpotService::relationPageBreak($relation['relation_page_break'] ?? null),
            'pdf_fixed_slot'=>array_key_exists('pdf_fixed_slot',$relation) ? self::flag($relation['pdf_fixed_slot']) : '1',
            'pdf_pallet_exchange'=>array_key_exists('pdf_pallet_exchange',$relation) ? self::flag($relation['pdf_pallet_exchange']) : '1',
            'table_fixed_side'=>self::fixedSide($relation),
            'pdf_features'=>array_key_exists('pdf_features',$relation) ? self::flag($relation['pdf_features']) : null,
            'adr'=>self::flag($relation['adr'] ?? '0'),
            'adr_text'=>trim((string)($relation['adr_text'] ?? '')),
            'adr_surcharge'=>trim((string)($relation['adr_surcharge'] ?? '')),
            'adr_unit'=>isset(self::ADR_UNITS[$relation['adr_unit'] ?? '']) ? (string)$relation['adr_unit'] : 'percent',
            'adr_display'=>isset(self::ADR_DISPLAYS[$relation['adr_display'] ?? '']) ? (string)$relation['adr_display'] : 'surcharge',
            'load_securing'=>trim((string)($relation['load_securing'] ?? '')),
            'special_notes'=>trim((string)($relation['special_notes'] ?? '')),
            'prices'=>$prices,
            'table_separators'=>self::separators($relation['table_separators'] ?? [],count($prices)),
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
            // Gewicht (Nutzerentscheidung 10.11.2026) und Lademitteltausch (Nutzerauftrag 26.11.2026) sind Teil der
            // Eindeutigkeit; Vergleich ohne Groß-/Kleinschreibung.
            // Empfänger zählt mit (Nutzerentscheidung 26.11.2026): gleiche Preiseigenschaften für verschiedene Empfänger erlaubt.
            // Lademittel je Preiszeile zählt mit (Nutzerentscheidung 27.11.2026).
            $key=mb_strtolower(trim((string)($price['weight'] ?? ''))).'|'.$price['fixed_slot'].'|'.$price['load_state'].'|'.($price['pallet_exchange'] ?? 'na')
                .'|'.strtoupper(trim((string)($price['load_equipment_code'] ?? ''))).'|'.trim((string)($price['load_quantity'] ?? ''))
                .'|'.mb_strtolower(implode('|',array_map(static fn(string $k): string => trim((string)($price[$k] ?? '')),array_keys(self::RECIPIENT_FIELDS))));
            if (isset($seen[$key])) { throw new DomainException($prefix.'Jede Kombination aus Gewicht, Fixplatz, Zustand, Lademitteltausch, Lademittel, Anzahl und Empfänger darf nur einmal vorkommen.'); }
            foreach (self::SHIPMENT_FIELDS as $field=>$label) {
                $value=(string)($price[$field] ?? '');
                // „-“ bei Paletten und Packungen je Sendung erlaubt (Nutzerauftrag 26.11.2026), Geplante Sendungen nur Zahl.
                if ($value==='-' && $field!=='planned_shipments') { continue; }
                if ($value!=='' && !preg_match('/^\d{1,6}$/D',$value)) { throw new DomainException($prefix.$label.' bitte als ganze Zahl'.($field!=='planned_shipments' ? ' oder „-“' : '').' angeben.'); }
            }
            $seen[$key]=true;
        }
        // „mit Fixplatz“ bleibt auch bei ausgeschaltetem „Fixplatz im PDF“ wählbar, ohne Sperre (Nutzerentscheidung 10.11.2026).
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

    /**
     * Bausteinpflege „Intermodale Zustellung“: vorhandene Intermodal-Vorbelegung erhalten und
     * „Ladungssicherung“ und „Besonderheiten“ für neue Relationen übernehmen (Nutzerauftrag 05.11.2026).
     */
    public static function libraryDefaults(array $defaultData, array $existingDefaultData, array $post): array
    {
        $defaultData['editor']='intermodal_route';
        if (isset($existingDefaultData['intermodal']) && is_array($existingDefaultData['intermodal'])) {
            $defaultData['intermodal']=$existingDefaultData['intermodal'];
        }
        $existing=is_array($existingDefaultData['intermodal_defaults'] ?? null) ? $existingDefaultData['intermodal_defaults'] : [];
        $value=static fn(string $field,string $key): string => array_key_exists($field,$post) && is_scalar($post[$field])
            ? mb_substr(trim((string)$post[$field]),0,self::MAX_RICH_TEXT)
            : (string)($existing[$key] ?? '');
        $defaultData['intermodal_defaults']=array_replace($existing,[
            'load_securing'=>$value('default_intermodal_load_securing','load_securing'),
            'special_notes'=>$value('default_intermodal_special_notes','special_notes'),
        ]);
        return $defaultData;
    }

    /** „Fixplatz im PDF“ (Nutzerauftrag 10.11.2026): Spalte, Werktagstabelle und Bezeichnungen nur bei eingeschaltetem Feld. */
    public static function showsFixedSlot(array $view): bool
    {
        return ($view['pdf_fixed_slot'] ?? '1')!=='0';
    }

    /** „Lademitteltausch im PDF“ (Nutzerauftrag 26.11.2026): Spalte und Bezeichnungsteil nur bei eingeschaltetem Feld. */
    public static function showsPalletExchange(array $view): bool
    {
        return ($view['pdf_pallet_exchange'] ?? '1')!=='0';
    }

    /**
     * „Merkmale im PDF“ (Nutzerauftrag 10.11.2026): ganze Zeile „Merkmale“ in PDF und Textfassung. Ohne gespeicherte
     * Einstellung, auch im Bestand, bei Neutral aus und bei Direkt ein (Nutzerentscheidung 10.11.2026).
     */
    public static function showsFeatures(array $view, bool $neutral): bool
    {
        $value=$view['pdf_features'] ?? null;
        return $value===null ? !$neutral : $value==='1';
    }

    public static function hasFixedSlotPrice(array $view): bool
    {
        foreach ($view['prices'] ?? [] as $price) { if (($price['fixed_slot'] ?? '0')==='1') { return true; } }
        return false;
    }

    /** Mindestens ein Preis der Relation hat ein Gewicht; sonst entfällt die PDF-Spalte „Gewicht“. */
    public static function hasWeight(array $view): bool
    {
        foreach ($view['prices'] ?? [] as $price) { if (trim((string)($price['weight'] ?? ''))!=='') { return true; } }
        return false;
    }

    /** Mindestens ein Preis mit Zustand „load“/„empty“; stehen alle auf „k. A.“, entfällt die PDF-Spalte „Zustand“. */
    public static function hasKnownLoadState(array $view): bool
    {
        foreach ($view['prices'] ?? [] as $price) { if (($price['load_state'] ?? 'na')!=='na') { return true; } }
        return false;
    }

    /** Mindestens ein Preis mit „mit“/„ohne Lademitteltausch“; stehen alle auf „k. A.“, entfällt die PDF-Spalte. */
    public static function hasKnownPalletExchange(array $view): bool
    {
        foreach ($view['prices'] ?? [] as $price) { if (($price['pallet_exchange'] ?? 'na')!=='na') { return true; } }
        return false;
    }

    public static function palletExchangeLabel(array $price): string
    {
        return self::PALLET_EXCHANGES[self::palletExchange($price)];
    }

    public static function fixedSlotLabel(array $price): string
    {
        return ($price['fixed_slot'] ?? '0')==='1' ? 'mit Fixplatz' : 'ohne Fixplatz';
    }

    public static function loadStateLabel(array $price): string
    {
        return self::LOAD_STATES[$price['load_state'] ?? 'na'] ?? 'k. A.';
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

    /** „Start → Ziel“ bzw. bei vice versa „Start ⇄ Ziel“ (gemeinsam für Relations-PDF und Zuschläge). */
    public static function routeLabel(array $relation, array $view): string
    {
        $from=trim((string)($relation['from_terminal']['name'] ?? ''));
        $to=trim((string)($relation['to_terminal']['name'] ?? ''));
        return ($from!==''?$from:'—').(($view['vice_versa'] ?? '0')==='1'?' ⇄ ':' → ').($to!==''?$to:'—');
    }

    /**
     * „Gewicht · Fixplatz · Zustand · Lademitteltausch“; ohne erfasstes Gewicht unverändert „Fixplatz · Zustand“.
     * Bei ausgeschaltetem „Fixplatz im PDF“ entfällt der Fixplatz-Teil (Nutzerentscheidung 10.11.2026).
     * Der Lademitteltausch wird nur bei „mit“/„ohne“ und eingeschaltetem „Lademitteltausch im PDF“ angehängt
     * (Nutzerentscheidung 26.11.2026); bestehende Bezeichnungen bleiben dadurch unverändert.
     */
    public static function priceLabel(array $price, bool $withFixedSlot=true, bool $withPalletExchange=true): string
    {
        $weight=trim((string)($price['weight'] ?? ''));
        $exchange=$withPalletExchange && self::palletExchange($price)!=='na' ? ' · '.self::palletExchangeLabel($price) : '';
        return ($weight!=='' ? $weight.' · ' : '').($withFixedSlot ? self::fixedSlotLabel($price).' · ' : '').self::loadStateLabel($price).$exchange;
    }

    public static function isAmount(string $value): bool
    {
        return (bool)preg_match('/^\s*(?:€|EUR)?\s*-?\d{1,3}(?:[.\s\x{00A0}]?\d{3})*(?:[,.]\d{1,2})?\s*(?:€|EUR)?\s*$/Du',$value);
    }

    /**
     * Empfänger und Mengen einer Preiszeile aus dem Formular. Vor der Umstellung geöffnete Formulare senden die Mengen
     * noch je Relation; dann gelten diese für alle Preiszeilen der Relation.
     */
    private static function priceExtrasFromPost(array $price, array $row, callable $text): array
    {
        $extras=[];
        foreach (self::RECIPIENT_FIELDS as $key=>$label) { $extras[$key]=$text($price[$key] ?? '',$key==='recipient_name' ? 200 : 80); }
        // Laufzeit je Preiszeile (Freitext, Nutzerentscheidung 26.11.2026); leer = Regellaufzeit der Relation in der PDF-Tabelle.
        $extras['transit_time']=$text($price['transit_time'] ?? '',200);
        // Lademittel je Preiszeile (Nutzerentscheidung 27.11.2026); leer = Lademittel der Relation. Bezeichnung setzt das Speichern.
        $extras['load_equipment_code']=strtoupper($text($price['load_equipment_code'] ?? '',80));
        // Anzahl je Preiszeile (Nutzerentscheidung 27.11.2026); leer = ohne Anzahl.
        $extras['load_quantity']=$text($price['load_quantity'] ?? '',20);
        $country=strtoupper($extras['recipient_country']);
        $extras['recipient_country']=preg_match('/^[A-Z]{2}$/D',$country) ? $country : '';
        foreach (self::SHIPMENT_FIELDS as $key=>$label) {
            // Tausenderpunkte und Leerzeichen der formatierten Anzeige entfernen; gespeichert werden nur Ziffern.
            $extras[$key]=preg_replace('/[.\s\x{00A0}]/u','',$text(array_key_exists($key,$price) ? $price[$key] : ($row[$key] ?? ''),12)) ?? '';
        }
        return $extras;
    }

    /** Darstellungswerte; ohne Mengen in der Preiszeile gelten gespeicherte Relationswerte (Vorbelegung). */
    private static function priceExtrasView(array $price, array $relation): array
    {
        $extras=[];
        foreach (self::RECIPIENT_FIELDS as $key=>$label) { $extras[$key]=is_scalar($price[$key] ?? null) ? trim((string)$price[$key]) : ''; }
        $extras['transit_time']=is_scalar($price['transit_time'] ?? null) ? trim((string)$price['transit_time']) : '';
        $extras['load_equipment_code']=is_scalar($price['load_equipment_code'] ?? null) ? strtoupper(trim((string)$price['load_equipment_code'])) : '';
        $extras['load_equipment_label']=is_scalar($price['load_equipment_label'] ?? null) ? trim((string)$price['load_equipment_label']) : '';
        $extras['load_quantity']=is_scalar($price['load_quantity'] ?? null) ? trim((string)$price['load_quantity']) : '';
        foreach (self::SHIPMENT_FIELDS as $key=>$label) {
            $value=array_key_exists($key,$price) ? $price[$key] : ($relation[$key] ?? '');
            $extras[$key]=is_scalar($value) ? trim((string)$value) : '';
        }
        return $extras;
    }

    /** Empfänger einer Preiszeile erfasst (Name, PLZ oder Ort). */
    public static function hasPriceRecipient(array $price): bool
    {
        foreach (['recipient_name','recipient_zip','recipient_city'] as $key) { if (trim((string)($price[$key] ?? ''))!=='') { return true; } }
        return false;
    }

    /** Feste Seite der Relation in der PDF-Tabelle; ohne Angabe (Bestand) „sender“. */
    public static function fixedSide(array $relation): string
    {
        $side=$relation['table_fixed_side'] ?? '';
        return $side==='recipient' || $side==='both' ? $side : 'sender';
    }

    /** Adressseiten, die bei der festen Seite als Zeile an der Tabelle stehen („both“: Absender und Empfänger). */
    public static function fixedStopSides(string $fixedSide): array
    {
        return $fixedSide==='both' ? ['sender','recipient'] : [$fixedSide==='recipient' ? 'recipient' : 'sender'];
    }

    /** Zwischenzeilen als Positionen 0…Anzahl Preise, aufsteigend, höchstens MAX_PRICES. */
    public static function separators(mixed $raw, int $priceCount): array
    {
        $positions=[];
        foreach (is_array($raw) ? array_slice(array_values($raw),0,self::MAX_PRICES) : [] as $value) {
            if (is_int($value) || (is_string($value) && preg_match('/^\d+$/D',$value))) { $positions[]=min((int)$value,$priceCount); }
        }
        sort($positions);
        return $positions;
    }

    private static function palletExchange(array $price): string
    {
        $value=$price['pallet_exchange'] ?? 'na';
        return is_string($value) && isset(self::PALLET_EXCHANGES[$value]) ? $value : 'na';
    }

    private static function flag(mixed $value): string
    {
        return in_array($value,['1',1,true,'on','true'],true) ? '1' : '0';
    }
}
