<?php
declare(strict_types=1);
namespace App\Services;

/**
 * Intermodal-Zuschläge aus dem Leistungskatalog (Nutzerauftrag 05.11.2026, fünfte Runde):
 * Ein Zuschlag im Baustein „Zusatzleistungen“/„Zuschläge“ einer Intermodal-Gruppe wird wahlweise nur als
 * Satz ausgewiesen oder je Relation und Preisvariante berechnet. Basis ist jeweils der reine Relationspreis;
 * Zuschläge rechnen nicht aufeinander. Prozent: Preis × Satz (mit Mindestwert), Euro: Betrag je Preisvariante
 * (je Lademittel). Der ADR-Zuschlag je Relation im Intermodal-Baustein bleibt davon unberührt.
 *
 * Die Berechnung ist rein: Sie liest ausschließlich die übergebenen Bausteine bzw. Relationen, damit Wenzel-
 * und Mandanten-PDF (erfasster Stand) dieselben Werte ergeben.
 */
final class IntermodalServiceSurcharge
{
    public const FREIGHT_TYPE='intermodal';
    public const FREIGHT_LABEL='Intermodal';
    public const KEY='relation_calculation';
    public const PER_RELATION='per_relation';
    public const OPTIONS=[''=>'nur ausweisen', self::PER_RELATION=>'je Relation berechnen'];
    public const AMOUNTS_KEY='relation_amounts';
    private const PERCENT_MODES=['percent','percent_freight','percent_freight_surcharge'];

    public static function normalize(mixed $value): string
    {
        return $value===self::PER_RELATION ? self::PER_RELATION : '';
    }

    /** 'percent' | 'eur' | null (Parameter ohne Bezug zum Frachtpreis bleiben reine Ausweisung). */
    public static function calculationKind(string $mode): ?string
    {
        if (in_array($mode,self::PERCENT_MODES,true)) { return 'percent'; }
        if ($mode==='absolute') { return 'eur'; }
        return OfferServiceCustomParameter::kind($mode);
    }

    public static function isPerRelation(array $item): bool
    {
        return self::normalize($item[self::KEY] ?? '')===self::PER_RELATION;
    }

    /** @param list<array> $items */
    public static function anyPerRelation(array $items): bool
    {
        foreach ($items as $item) { if (is_array($item) && self::isPerRelation($item)) { return true; } }
        return false;
    }

    /**
     * Berechnete Zeilen eines Zuschlags.
     * @param list<array> $relations Relationen der Intermodal-Bausteine derselben Gruppe
     * @return list<array{label:string,amount:string}>
     */
    public static function lines(array $item, array $relations): array
    {
        if (!self::isPerRelation($item) || !empty($item['included'])) { return []; }
        $kind=self::calculationKind((string)($item['price_mode'] ?? 'absolute'));
        $rawValue=trim((string)($item['price_value'] ?? ''));
        if ($kind===null || $rawValue==='') { return []; }
        $value=OfferFreightSpotService::decimalFloat($rawValue);
        $rawMinimum=trim((string)($item['minimum_value'] ?? ''));
        $minimum=$kind==='percent' && $rawMinimum!=='' ? OfferFreightSpotService::decimalFloat($rawMinimum) : null;
        $lines=[];
        foreach (array_values($relations) as $index=>$relation) {
            if (!is_array($relation)) { continue; }
            $view=IntermodalRelationData::view($relation);
            // Ohne Start- und Zielterminal (Ausgabe „Tabelle“) nur „Relation 01“ (Nutzerentscheidung 27.11.2026).
            $hasTerminal=trim((string)($relation['from_terminal']['name'] ?? ''))!=='' || trim((string)($relation['to_terminal']['name'] ?? ''))!=='';
            $prefix='Relation '.str_pad((string)($index+1),2,'0',STR_PAD_LEFT).($hasTerminal ? ': '.IntermodalRelationData::routeLabel($relation,$view) : '');
            foreach ($view['prices'] as $price) {
                $base=OfferFreightSpotService::priceFloat((string)$price['price']);
                $amount=$kind==='percent' ? $base*$value/100 : $value;
                if ($minimum!==null) { $amount=max($amount,$minimum); }
                $lines[]=[
                    'label'=>$prefix.' · '.IntermodalRelationData::priceLabel($price,IntermodalRelationData::showsFixedSlot($view),IntermodalRelationData::showsPalletExchange($view)),
                    'amount'=>\App\Views\OfferFreightSpotRenderer::moneyText(round($amount,2),true),
                ];
            }
        }
        return $lines;
    }

    /**
     * Ergänzt berechnete Beträge an Zuschlägen mit „je Relation berechnen“; andere Zeilen bleiben unverändert.
     * @param list<array> $items
     * @param list<array> $relations
     */
    public static function enrich(array $items, array $relations): array
    {
        foreach ($items as $index=>$item) {
            if (!is_array($item)) { continue; }
            unset($items[$index][self::AMOUNTS_KEY]);
            $lines=self::lines($item,$relations);
            if ($lines) { $items[$index][self::AMOUNTS_KEY]=$lines; }
        }
        return $items;
    }

    /**
     * Relationen der Intermodal-Bausteine (Terminalmodus) in derselben Logistikgruppe wie $childId.
     * @param list<array> $blocks Bausteine des Angebots (aktiv)
     */
    public static function relationsForChild(array $blocks, int $childId): array
    {
        $parent=OfferLogisticsContextService::parentForChild($blocks,$childId);
        $parentId=(int)($parent['id'] ?? 0);
        if ($parentId<=0) { return []; }
        $relations=[];
        foreach ($blocks as $block) {
            if (!is_array($block) || OfferBlockEditorRegistry::kind($block)!=='intermodal_route') { continue; }
            if ((int)(OfferLogisticsContextService::parentForChild($blocks,(int)($block['id'] ?? 0))['id'] ?? 0)!==$parentId) { continue; }
            $relations=array_merge($relations,self::relationsFromData(OfferBlockDataService::effectiveInstanceData($block)));
        }
        return $relations;
    }

    /** Relationen aus Intermodal-Bausteindaten; Altinstanzen ohne Terminalmodus haben keine Preisvarianten. */
    public static function relationsFromData(array $data): array
    {
        $data=IntermodalOfferService::effectiveData($data);
        if (($data['entry_mode'] ?? '')!=='ftl_terminals') { return []; }
        return array_values(array_filter(IntermodalQuickEntryService::relations($data),'is_array'));
    }
}
