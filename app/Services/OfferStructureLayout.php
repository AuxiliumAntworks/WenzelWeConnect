<?php
declare(strict_types=1);
namespace App\Services;

/** Shared structure algorithm with explicit rules; never loads or repairs the rule table. */
final class OfferStructureLayout
{
    public function __construct(private readonly array $rules) {}

    public function rule(string $area): array {
        $rules = $this->rules;
        return $rules[$area] ?? ['area_key'=>$area,'label'=>$area,'parent_key'=>'','sort_order'=>8500,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>1];
    }

    public function superblockDefinitions(): array {
        $defs = [];
        $rules = $this->rules;
        foreach ($rules as $area => $rule) {
            if ((int)($rule['is_superblock'] ?? 0) !== 1) { continue; }
            $defs[$area] = [
                'label'=>(string)($rule['label'] ?? $area),
                'child_areas'=>[],
                'default_child_labels'=>[],
            ];
        }
        foreach ($rules as $area => $rule) {
            $parent = (string)($rule['parent_key'] ?? '');
            if ($parent !== '' && isset($defs[$parent])) {
                $defs[$parent]['child_areas'][] = $area;
                $defs[$parent]['default_child_labels'][$area] = (string)($rule['label'] ?? $area);
            }
        }
        return $defs;
    }

    public function isSuperblockArea(string $area): bool {
        return isset($this->superblockDefinitions()[$area]);
    }

    public function area(array $block): string {
        if (\App\Services\OfferBlockEditorRegistry::isInterleaf($block)) { return $this->interleafArea($block); }
        // A future-insertion default is frozen on the new instance, never read from its library.
        $fixed = trim((string)($block['structure_fixed_area_key'] ?? ''));
        if ($fixed !== '') { return $fixed; }
        $existing = trim((string)($block['structure_area'] ?? ''));
        $explicitLibraryArea = trim((string)($block['library_structure_area_key'] ?? $block['structure_area_key'] ?? ''));
        if ($explicitLibraryArea !== '') {
            $rule = $this->rule($explicitLibraryArea);
            if (!empty($rule['is_active'])) { return $explicitLibraryArea; }
        }
    
        $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
        $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
        $kind = method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') ? strtolower(trim((string)\App\Services\OfferBlockEditorRegistry::kind($block))) : '';
        $blob = OfferStructureService::lowerBlob($block);
    
        // Kanonische Bausteintypen haben immer Vorrang vor gespeicherten Altwerten.
        // Bestehende Angebote enthalten teilweise noch structure_area=general. Würde dieser
        // Wert zuerst ausgewertet, verlieren Logistik-Children ihre Hierarchie, Nummerierung
        // und die bereichsbezogene Pfeil-Reihung.
        if (\App\Services\OfferBlockNumberingService::isExempt($block)) { return 'front'; }
        if (method_exists(\App\Services\OfferPaymentTermsService::class, 'isPaymentTermsBlock') && \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { return 'logistics_payment_terms'; }
        if ($kind === 'logistics_group' || $code === 'logistics.services' || $code === 'logistics.bundle' || str_contains($code, 'logistics.') || str_contains($blob, 'logistik-leistungen')) { return 'logistics_container'; }
        if ($kind === 'acceptance_signature') { return isset($this->rules['contact_acceptance']) ? 'contact_acceptance' : 'general'; }
        if ($kind === 'contact_group' || $code === 'wenzel.contact_group' || $code === 'contact.group' || str_contains($code, 'contact.group')) { return 'contact_container'; }
        if ($kind === 'contact_placeholder' && method_exists(\App\Services\OfferContactBlockService::class, 'isCompany') && \App\Services\OfferContactBlockService::isCompany($block)) { return 'contact_company'; }
        if ($kind === 'contact_placeholder' && method_exists(\App\Services\OfferContactBlockService::class, 'isPersons') && \App\Services\OfferContactBlockService::isPersons($block)) { return 'contact_persons'; }
        if ($kind === 'contact_placeholder' && method_exists(\App\Services\OfferContactBlockService::class, 'isBooking') && \App\Services\OfferContactBlockService::isBooking($block)) { return 'contact_booking'; }
        // Lagerlogistik ist ein eigener Logistik-Subbaustein. Diese kanonische
        // Erkennung muss vor der Übernahme alter structure_area-Werte erfolgen,
        // da bestehende Instanzen häufig noch als general gespeichert sind.
        if ($kind === 'warehouse_logistics' || in_array($code, ['warehouse.logistics','logistics.warehouse','lagerlogistik'], true) || str_contains($group, 'warehouse_logistics') || str_contains($blob, 'lagerlogistik')) { return 'warehouse_logistics'; }
        if ($kind === 'ftl_price_list') { return 'road_freight'; }
        if ($kind === 'freight_spot' || $code === 'freight.spot' || $code === 'freight_costs.spot' || str_contains($code, 'freight.spot') || str_contains($group, 'freight_spot') || str_contains($blob, 'frachtkosten spot')) { return 'road_freight'; }
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block) || str_contains($group, 'freight_cost') || str_contains($code, 'freight.table') || str_contains($blob, 'frachtkosten-tabelle')) { return 'road_freight'; }
        if ($kind === 'destination' || \App\Services\OfferBlockEditorRegistry::isDestination($block) || str_contains($group, 'destination') || str_contains($code, 'destination') || str_contains($blob, 'destinationen')) { return 'road_destination'; }
        if (OfferServiceSections::isSurcharge($block)) { return 'road_surcharge'; }
        if (($kind === 'service_options' && !\App\Services\OfferBlockEditorRegistry::isAdditionalServices($block)) || \App\Services\OfferBlockEditorRegistry::isTransitTime($block) || str_contains($group, 'timetable') || str_contains($code, 'transit') || str_contains($blob, 'laufzeit')) { return 'road_transit'; }
    
        // Mehrkosten und Zuschläge sind ausdrücklich KEINE Logistik-Unterpunkte.
        // Die Prüfung muss vor Zusatzleistungen erfolgen; insbesondere darf
        // costs_additional nicht durch eine unscharfe Suche nach "additional"
        // als road_additional klassifiziert werden.
        if (str_contains($blob, 'mehrkosten') || str_contains($code, 'additional_costs') || $group === 'costs_additional' || str_contains($group, 'costs_additional')) { return 'charges_extra'; }
        if (str_contains($blob, 'svs') || str_contains($blob, 'versicherung') || str_contains($code, 'surcharge.svs')) { return 'charges_insurance'; }
    
        // Zusatzleistungen tragen historisch ebenfalls den Präfix "surcharge.".
        // Deshalb muss der konkrete Bausteintyp vor der allgemeinen Zuschlagsregel
        // erkannt werden. Andernfalls bleiben Altangebote fälschlich als
        // charges_surcharge/Hauptpunkt gespeichert und erhalten z. B. die Nummer 2.
        if (\App\Services\OfferBlockEditorRegistry::isAdditionalServices($block) || $group === 'services_additioal' || $group === 'services_additional' || str_contains($code, 'additional_services') || str_contains($blob, 'zusatzleistung')) { return 'road_additional'; }
    
        if (str_contains($blob, 'mautzuschlag') || str_contains($blob, 'treibstoff') || str_contains($blob, 'tauschgebühr') || str_contains($blob, 'tauschgebuehr') || str_contains($blob, 'längenzuschlag') || str_contains($blob, 'laengenzuschlag') || str_contains($blob, 'gefahrgut') || str_contains($blob, 'übermaß') || str_contains($blob, 'uebermass') || $group === 'surcharges' || str_contains($code, 'surcharge.')) { return 'charges_surcharge'; }
    
        // Kanonische Erkennung hat Vorrang. Alte Parent-/Area-Werte werden nur für
        // unbekannte Bausteintypen übernommen.
        if ($existing !== '' && !in_array($existing, ['road_additional','logistics_container','charges_container'], true)) { return $existing; }
    
        if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block)) { return 'logistics_container'; }
        if (method_exists(\App\Services\OfferContactBlockService::class, 'isGroup') && \App\Services\OfferContactBlockService::isGroup($block)) { return 'contact_container'; }
        if (str_contains($code, 'rail.group') || str_contains($code, 'schiene.group') || str_contains($blob, 'überbaustein schiene')) { return 'rail_container'; }
        if (str_contains($code, 'sea.group') || str_contains($code, 'seefracht.group') || str_contains($blob, 'überbaustein seefracht')) { return 'sea_container'; }
        if (str_contains($code, 'air.group') || str_contains($code, 'luftfracht.group') || str_contains($blob, 'überbaustein luftfracht')) { return 'air_container'; }
    
        if (method_exists(\App\Services\OfferContactBlockService::class, 'isCompany') && \App\Services\OfferContactBlockService::isCompany($block)) { return 'contact_company'; }
        if (method_exists(\App\Services\OfferContactBlockService::class, 'isPersons') && \App\Services\OfferContactBlockService::isPersons($block)) { return 'contact_persons'; }
        if (method_exists(\App\Services\OfferContactBlockService::class, 'isBooking') && \App\Services\OfferContactBlockService::isBooking($block)) { return 'contact_booking'; }
    
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block) || str_contains($group, 'freight_cost') || str_contains($code, 'freight.table') || str_contains($blob, 'frachtkosten-tabelle')) {
            return 'road_freight';
        }
        if (\App\Services\OfferBlockEditorRegistry::isDestination($block) || str_contains($group, 'destination') || str_contains($code, 'destination') || str_contains($blob, 'destinationen')) {
            return 'road_destination';
        }
        if (\App\Services\OfferBlockEditorRegistry::isTransitTime($block) || str_contains($group, 'timetable') || str_contains($code, 'transit') || str_contains($blob, 'laufzeit')) {
            return 'road_transit';
        }
        if (\App\Services\OfferBlockEditorRegistry::isAdditionalServices($block) || str_contains($group, 'additional') || str_contains($code, 'additional_services') || str_contains($blob, 'zusatzleistung')) {
            return 'road_additional';
        }
    
        if ($kind === 'intermodal_route' || str_contains($code, 'intermodal') || str_contains($blob, 'intermodal') || str_contains($blob, 'intermodale zustellung') || str_contains($group, 'intermodal')) { return 'intermodal_delivery'; }
        if (str_contains($blob, 'schiene') || str_contains($blob, 'rail') || str_contains($group, 'rail')) { return 'rail'; }
        if (str_contains($blob, 'seefracht') || str_contains($blob, 'schiff') || str_contains($blob, 'sea') || str_contains($group, 'sea')) { return 'sea'; }
        if (str_contains($blob, 'luftfracht') || str_contains($blob, 'flug') || str_contains($blob, 'air') || str_contains($group, 'air')) { return 'air'; }
    
        if (str_contains($blob, 'mehrkosten') || str_contains($code, 'additional_costs') || str_contains($group, 'costs_additional')) { return 'charges_extra'; }
        if (str_contains($blob, 'svs') || str_contains($blob, 'versicherung') || str_contains($code, 'surcharge.svs')) { return 'charges_insurance'; }
        if (\App\Services\OfferBlockEditorRegistry::isAdditionalServices($block) || $group === 'services_additioal' || $group === 'services_additional' || str_contains($code, 'additional_services') || str_contains($blob, 'zusatzleistung')) { return 'road_additional'; }
        if (str_contains($blob, 'mautzuschlag') || str_contains($blob, 'treibstoff') || str_contains($blob, 'tauschgebühr') || str_contains($blob, 'tauschgebuehr') || str_contains($blob, 'längenzuschlag') || str_contains($blob, 'laengenzuschlag') || str_contains($blob, 'gefahrgut') || str_contains($blob, 'übermaß') || str_contains($blob, 'uebermass') || str_contains($group, 'surcharge') || str_contains($code, 'surcharge.')) { return 'charges_surcharge'; }
        if (str_contains($group, 'terms') || str_contains($code, 'terms') || str_contains($blob, 'bedingungen')) { return 'terms'; }
    
        return 'general';
    }

    /** Nutzerentscheidung 10.11.2026: ein Zwischenblatt ist immer Hauptpunkt, nie Teil eines Überbausteins. */
    public function isInterleafArea(string $area): bool {
        $rule = $this->rules[$area] ?? null;
        return $area !== 'front' && is_array($rule) && !empty($rule['is_active'])
            && trim((string)($rule['parent_key'] ?? '')) === '' && !$this->isSuperblockArea($area);
    }

    private function interleafArea(array $block): string {
        foreach ([$block['structure_fixed_area_key'] ?? '', $block['library_structure_area_key'] ?? $block['structure_area_key'] ?? ''] as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate !== '' && $this->isInterleafArea($candidate)) { return $candidate; }
        }
        return 'general';
    }

    public function areaWeight(string $area): int {
        return (int)($this->rule($area)['sort_order'] ?? 8500);
    }

    /** @return list<int> Sortierposition vom Hauptbereich bis zum Unterbereich. */
    private function areaOrderPath(string $area): array {
        $path = [];
        $seen = [];
        while ($area !== '' && !isset($seen[$area])) {
            $seen[$area] = true;
            $rule = $this->rule($area);
            array_unshift($path, (int)($rule['sort_order'] ?? 8500));
            $parent = (string)($rule['order_parent_key'] ?? $rule['parent_key'] ?? '');
            $area = isset($this->rules[$parent]) ? $parent : '';
        }
        return $path;
    }

    private function compareAreas(string $a, string $b): int {
        $left = $this->areaOrderPath($a);
        $right = $this->areaOrderPath($b);
        foreach ($left as $index => $position) {
            if (!array_key_exists($index, $right)) { return 1; }
            if ($position !== $right[$index]) { return $position <=> $right[$index]; }
        }
        return count($left) <=> count($right);
    }

    public function parentAreaForChild(string $area): string {
        return OfferStructureService::superblockAreaForChild($area);
    }

    public function sortBlocks(array $blocks): array {
        $decorated = [];
        foreach ($blocks as $idx => $block) {
            $block['_structure_area'] = $this->area($block);
            $block['_structure_weight'] = $this->areaWeight($block['_structure_area']);
            $block['_structure_rank'] = OfferStructureService::effectiveRank($block);
            $block['_manual_rank'] = (int)($block['structure_manual_order'] ?? 0);
            $block['_original_index'] = $idx;
            $decorated[] = $block;
        }
    
        usort($decorated, function(array $a, array $b): int {
            $areaA = (string)($a['_structure_area'] ?? '');
            $areaB = (string)($b['_structure_area'] ?? '');
    
            // Deckblatt/Einleitung bleiben immer ganz vorne.
            $frontA = $areaA === 'front';
            $frontB = $areaB === 'front';
            if ($frontA !== $frontB) { return $frontA ? -1 : 1; }
    
            // Die zentrale Angebotsstruktur führt; manuelle Positionen ordnen
            // nur mehrere Bausteine desselben Strukturbereichs.
            $areaCompare = $this->compareAreas($areaA, $areaB);
            if ($areaCompare !== 0) { return $areaCompare; }

            $ra = (int)($a['_structure_rank'] ?? 999999);
            $rb = (int)($b['_structure_rank'] ?? 999999);
            if ($ra !== $rb) { return $ra <=> $rb; }
    
            $sa = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 999999);
            $sb = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 999999);
            if ($sa !== $sb) { return $sa <=> $sb; }
    
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });
    
        return $decorated;
    }

    public function units(array $blocks): array {
        if (OfferServiceGroupLayout::hasGroups($blocks)) return OfferServiceGroupLayout::units($blocks, $this);
        // Der frühere Zahlungsbedingungen-Systembaustein ist nur noch eine
        // technische Altdatenquelle und kein sichtbarer Dokumentbaustein.
        $blocks = array_values(array_filter($blocks, fn(array $block): bool => !\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)));
        $ordered = $this->sortBlocks($blocks);
    
        $blockById = [];
        $superblocksByArea = [];
        foreach ($ordered as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id > 0) { $blockById[$id] = $block; }
            $area = $this->area($block);
            if ($this->isSuperblockArea($area)) {
                $superblocksByArea[$area][] = $block;
            }
        }
    
        $childrenByParentId = [];
        $unassignedChildrenByParentArea = [];
        $standalone = [];
    
        /*
         * v575: Altangebote und bereits angelegte Angebote enthalten die fachlich
         * korrekte Zuordnung häufig noch in logistics_child_ids/contact_child_ids,
         * während structure_parent_id noch leer ist. Diese Information darf nicht
         * verworfen werden. Andernfalls werden bei mehreren Überbausteinen alle
         * nachfolgenden Kinder anhand ihrer Position häufig dem letzten Parent
         * zugeordnet. Die Legacy-Auswahl wird deshalb als verbindlicher zweiter
         * Zuordnungsweg direkt nach structure_parent_id übernommen.
         */
        $legacyParentByChildId = [];
        foreach ($ordered as $parentCandidate) {
            $parentId = (int)($parentCandidate['id'] ?? 0);
            if ($parentId <= 0) { continue; }
            $parentArea = $this->area($parentCandidate);
            if (!$this->isSuperblockArea($parentArea)) { continue; }
    
            $parentData = \App\Services\OfferBlockDataService::structureChildData($parentCandidate);
            $legacyIds = [];
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($parentCandidate)) {
                $legacyIds = is_array($parentData['logistics_child_ids'] ?? null) ? $parentData['logistics_child_ids'] : [];
            } elseif (\App\Services\OfferContactBlockService::isGroup($parentCandidate)) {
                $legacyIds = is_array($parentData['contact_child_ids'] ?? null) ? $parentData['contact_child_ids'] : [];
            }
            foreach ($legacyIds as $legacyChildId) {
                $legacyChildId = (int)$legacyChildId;
                // Erste eindeutige Zuordnung gewinnt. Doppelte Altzuordnungen dürfen
                // ein Kind nicht zwischen mehreren Parents wandern lassen.
                if ($legacyChildId > 0 && !isset($legacyParentByChildId[$legacyChildId])) {
                    $legacyParentByChildId[$legacyChildId] = $parentId;
                }
            }
        }
    
        foreach ($ordered as $block) {
            $id = (int)($block['id'] ?? 0);
            $area = $this->area($block);
    
            if ($this->isSuperblockArea($area)) {
                continue;
            }
    
            $parentArea = $this->parentAreaForChild($area);
            if ($parentArea !== '') {
                $explicitParentId = (int)($block['structure_parent_id'] ?? 0);
                if ($explicitParentId > 0 && isset($blockById[$explicitParentId]) && $this->area($blockById[$explicitParentId]) === $parentArea) {
                    $childrenByParentId[$explicitParentId][] = $block;
                } else {
                    $legacyParentId = (int)($legacyParentByChildId[$id] ?? 0);
                    if ($legacyParentId > 0 && isset($blockById[$legacyParentId]) && $this->area($blockById[$legacyParentId]) === $parentArea) {
                        $childrenByParentId[$legacyParentId][] = $block;
                    } else {
                        $unassignedChildrenByParentArea[$parentArea][] = $block;
                    }
                }
                continue;
            }
    
            $standalone[] = $block;
        }
    
        // Nicht explizit zugeordnete Children werden nicht pauschal dem ersten Überbaustein zugeordnet.
        // Bei mehreren Überbausteinen derselben Area zählt die sichtbare Position:
        // Child gehört zum letzten passenden Überbaustein davor; wenn keiner davor liegt, zum ersten danach.
        foreach ($unassignedChildrenByParentArea as $parentArea => $children) {
            $parents = $superblocksByArea[$parentArea] ?? [];
            if (!$parents) {
                continue;
            }
    
            $parentPositions = [];
            foreach ($parents as $parent) {
                $parentPositions[(int)$parent['id']] = (int)($parent['structure_manual_order'] ?? $parent['document_sort_order'] ?? $parent['sort_order'] ?? $parent['id'] ?? 0);
            }
    
            foreach ($children as $child) {
                if ($parentArea === 'logistics_container' && OfferStructureService::childRequiresExplicitParent($child)) {
                    continue;
                }
    
                $childPos = (int)($child['structure_manual_order'] ?? $child['document_sort_order'] ?? $child['sort_order'] ?? $child['id'] ?? 0);
                $bestParentId = 0;
                $bestBeforePos = PHP_INT_MIN;
    
                foreach ($parents as $parent) {
                    $pid = (int)($parent['id'] ?? 0);
                    $ppos = $parentPositions[$pid] ?? 0;
                    if ($ppos <= $childPos && $ppos >= $bestBeforePos) {
                        $bestBeforePos = $ppos;
                        $bestParentId = $pid;
                    }
                }
    
                if ($bestParentId <= 0) {
                    $bestAfterPos = PHP_INT_MAX;
                    foreach ($parents as $parent) {
                        $pid = (int)($parent['id'] ?? 0);
                        $ppos = $parentPositions[$pid] ?? 0;
                        if ($ppos >= $childPos && $ppos < $bestAfterPos) {
                            $bestAfterPos = $ppos;
                            $bestParentId = $pid;
                        }
                    }
                }
    
                if ($bestParentId <= 0) {
                    $bestParentId = (int)($parents[0]['id'] ?? 0);
                }
    
                if ($bestParentId > 0) {
                    $childrenByParentId[$bestParentId][] = $child;
                }
            }
        }
    
        $units = [];
        $usedParentIds = [];
        $usedStandaloneIds = [];
    
        foreach ($ordered as $block) {
            $area = $this->area($block);
            $id = (int)($block['id'] ?? 0);
    
            if ($area === 'front') {
                $units[] = ['parent'=>$block, 'children'=>[], 'area'=>$area];
                $usedStandaloneIds[$id] = true;
                continue;
            }
    
            if ($this->isSuperblockArea($area)) {
                $units[] = [
                    'parent'=>$block,
                    'children'=>$this->sortBlocks($childrenByParentId[$id] ?? []),
                    'area'=>$area,
                ];
                $usedParentIds[$id] = true;
                continue;
            }
    
            $parentArea = $this->parentAreaForChild($area);
            if ($parentArea !== '') { continue; }
    
            if (!isset($usedStandaloneIds[$id])) {
                $units[] = ['parent'=>$block, 'children'=>[], 'area'=>$area];
                $usedStandaloneIds[$id] = true;
            }
        }
    
        // Falls es Children gibt, deren Parent nicht sichtbar/aktiv ist, bleiben sie als eigene Unit sichtbar.
        foreach ($childrenByParentId as $parentId => $children) {
            if (isset($usedParentIds[$parentId])) { continue; }
            foreach ($this->sortBlocks($children) as $child) {
                $units[] = ['parent'=>$child, 'children'=>[], 'area'=>$this->area($child)];
            }
        }
    
        // An optional signature remains printable when no contact container was selected.
        if (empty($superblocksByArea['contact_container'])) {
            foreach ($unassignedChildrenByParentArea['contact_container'] ?? [] as $child) {
                if ($this->area($child) === 'contact_acceptance') {
                    $units[] = ['parent'=>$child, 'children'=>[], 'area'=>'contact_acceptance'];
                }
            }
        }

        // Hauptbereiche folgen derselben globalen Struktur wie die Bibliothek.
        // Wiederholungen eines Bereichs behalten ihre individuelle Reihenfolge.
        usort($units, function(array $a, array $b): int {
            $areaA = $this->area($a['parent'] ?? []);
            $areaB = $this->area($b['parent'] ?? []);
    
            $frontA = $areaA === 'front';
            $frontB = $areaB === 'front';
            if ($frontA !== $frontB) { return $frontA ? -1 : 1; }
    
            $areaCompare = $this->compareAreas($areaA, $areaB);
            if ($areaCompare !== 0) { return $areaCompare; }

            $rankA = OfferStructureService::effectiveRank($a['parent'] ?? []);
            $rankB = OfferStructureService::effectiveRank($b['parent'] ?? []);
            if ($rankA !== $rankB) { return $rankA <=> $rankB; }
    
            return (int)(($a['parent']['id'] ?? 0)) <=> (int)(($b['parent']['id'] ?? 0));
        });
    
        return OfferManualOrder::units($units);
    }
}
