<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use Throwable;

final class OfferLogisticsContextService
{
    public static function recipientCountryForOffer(int $offerId): string {
        if ($offerId <= 0) { return ''; }
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return ''; }
            $stmt = $pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1 ORDER BY document_sort_order, sort_order, id');
            $stmt->execute([':offer_id' => $offerId]);
            foreach ($stmt->fetchAll() as $block) {
                if (\App\Services\OfferBlockEditorRegistry::kind($block) !== 'destination') { continue; }
                $country = \App\Services\OfferDestinationService::recipientCountryFromData(\App\Services\OfferBlockDataService::effectiveInstanceData($block));
                if ($country !== '') { return $country; }
            }
        } catch (Throwable) {}
        return '';
    }

    public static function parentForChild(array $blocks, int $childId): ?array {
        if ($childId <= 0) { return null; }
        foreach ($blocks as $child) {
            if ((int)($child['id'] ?? 0) !== $childId) { continue; }
            $parentId = (int)($child['service_group_id'] ?? $child['structure_parent_id'] ?? 0);
            if ($parentId <= 0) { break; }
            foreach ($blocks as $parent) {
                if ((int)($parent['id'] ?? 0) === $parentId && \App\Services\OfferBlockEditorRegistry::isLogisticsGroup($parent)) {
                    return $parent;
                }
            }
            break;
        }
        foreach (\App\Services\OfferStructureService::units($blocks) as $unit) {
            $parent = (array)($unit['parent'] ?? []);
            if (!\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($parent)) { continue; }
            foreach ((array)($unit['children'] ?? []) as $child) {
                if ((int)($child['id'] ?? 0) === $childId) { return $parent; }
            }
        }
        return null;
    }

    public static function freightTypeOptions(bool $includeGeneral = true): array {
        $options = [
            'piece_goods' => 'Stückgut',
            'ltl' => 'Teilladung',
            'ftl' => 'Komplettladung',
            'warehouse' => 'Lager',
        ];
        return $includeGeneral ? ['general' => 'Allgemeine Logistik'] + $options : $options;
    }

    public static function normalizeFreightType(mixed $value, string $default = 'general'): string {
        $value = strtolower(trim((string)$value));
        $aliases = [
            'piecegoods' => 'piece_goods',
            'piece_gut' => 'piece_goods',
            'stueckgut' => 'piece_goods',
            'stückgut' => 'piece_goods',
            'lt' => 'ltl',
            'lagerlogistik' => 'warehouse',
            'lager' => 'warehouse',
        ];
        $value = $aliases[$value] ?? $value;
        return array_key_exists($value, self::freightTypeOptions(true)) ? $value : $default;
    }

    public static function freightTypeLabel(mixed $value): string {
        // Kontext-Frachtart der Leistungsgruppe Intermodal; bewusst nicht in den Frachtart-Auswahllisten.
        if ($value === IntermodalServiceSurcharge::FREIGHT_TYPE) { return IntermodalServiceSurcharge::FREIGHT_LABEL; }
        $type = self::normalizeFreightType($value);
        return self::freightTypeOptions(true)[$type] ?? 'Allgemeine Logistik';
    }

    public static function freightTypeFromBlock(array $block): ?string {
        if (OfferBlockEditorRegistry::isFreightSpot($block)) {
            $context = self::spotContext([$block]);
            if ($context['types']) {
                return count($context['types']) === 1 ? $context['types'][0] : 'general';
            }
        }
        $parts = [
            $block['block_code'] ?? '',
            $block['code'] ?? '',
            $block['library_code'] ?? '',
            $block['block_type'] ?? '',
            $block['library_name'] ?? '',
            $block['title'] ?? '',
            $block['library_default_title'] ?? '',
        ];
        $haystack = mb_strtolower(implode(' ', array_map(static fn($value): string => trim((string)$value), $parts)), 'UTF-8');
        $hasLtl = preg_match('/(^|[^a-z0-9])ltl([^a-z0-9]|$)/iu', $haystack) === 1;
        $hasFtl = preg_match('/(^|[^a-z0-9])ftl([^a-z0-9]|$)/iu', $haystack) === 1;
        if ($hasLtl xor $hasFtl) { return $hasLtl ? 'ltl' : 'ftl'; }
        if (str_contains($haystack, 'stückgut') || str_contains($haystack, 'stueckgut') || str_contains($haystack, 'piece_goods')) {
            return 'piece_goods';
        }
        return null;
    }

    public static function freightTypeFromParent(array $parent, array $blocks = []): string {
        // Leistungsgruppe Intermodal: Laufzeiten/Zusatzleistungen/Zuschläge aus der Katalog-Frachtart „Intermodal“.
        if (OfferServiceGroupPolicy::isGroup($parent) && ($parent['service_group_kind'] ?? '') === IntermodalServiceSurcharge::FREIGHT_TYPE) {
            return IntermodalServiceSurcharge::FREIGHT_TYPE;
        }
        $data = \App\Services\OfferBlockDataService::effectiveInstanceData($parent);
        $stored = OfferServiceGroupPolicy::isGroup($parent) ? self::normalizeFreightType($parent['service_group_kind']) : trim((string)($data['freight_type'] ?? ''));
        if ($blocks) {
            $sections = self::groupSections($blocks, $parent);
            // Die Frachtkosten-Tabelle ist die fachlich maßgebliche Definition.
            // Dadurch steuert z. B. dort gespeichertes LTL auch die Geschwister-
            // bausteine Laufzeiten und Zusatzleistungen derselben Logistik-Gruppe.
            foreach ((array)($sections['freight'] ?? []) as $freightBlock) {
                $blockType = self::freightTypeFromBlock((array)$freightBlock);
                $freightData = \App\Services\OfferBlockDataService::effectiveInstanceData((array)$freightBlock);
                $freightStored = trim((string)($freightData['freight_type'] ?? ''));
                // Nur spezialisierte LTL-/FTL-Bausteine definieren die Art allein
                // durch ihren Typ. Bei der allgemeinen Frachtkosten-Tabelle hat die
                // gespeicherte Auswahl Vorrang vor historischen Stückgut-Namen.
                if (OfferBlockEditorRegistry::isFreightSpot((array)$freightBlock) && $blockType !== null) { return $blockType; }
                if (in_array($blockType, ['ltl', 'ftl'], true)) { return $blockType; }
                if ($freightStored !== '') {
                    return self::normalizeFreightType($freightStored, 'piece_goods');
                }
                if ($blockType !== null) { return $blockType; }
            }
            if ($stored !== '') {
                return self::normalizeFreightType($stored);
            }
            if (!empty($sections['freight'])) { return 'piece_goods'; }
            if (!empty($sections['warehouse'])) { return 'warehouse'; }
        }
        if ($stored !== '') {
            return self::normalizeFreightType($stored);
        }
        return 'general';
    }

    public static function freightTypeForChild(int $offerId, int $childId): string {
        if ($offerId <= 0 || $childId <= 0) { return 'general'; }
        $blocks = self::blocksForOffer($offerId);
        if (!$blocks) { return 'general'; }
        $parent = self::parentForChild($blocks, $childId);
        $parentType = null;
        if ($parent) {
            if (OfferServiceGroupPolicy::isGroup($parent)) {
                return self::freightTypeFromParent($parent,$blocks);
            }
            $parentType = self::freightTypeFromParent($parent, $blocks);
            $parentSections = self::groupSections($blocks, $parent);
            // Bei sauber zugeordneten Gruppen bleibt die lokale Matrix maßgeblich.
            // Historische Angebote können jedoch einen Laufzeiten-Baustein bereits
            // einem Parent zuordnen, während die einzige Frachtmatrix noch ohne
            // beziehungsweise mit einer alten Parent-Zuordnung gespeichert ist.
            // Eine alte Stückgut-Vorgabe des Parents darf diese eindeutige Matrix
            // dann nicht überstimmen; hierfür läuft unten der globale Eindeutigkeits-
            // fallback weiter.
            if (!empty($parentSections['freight'])
                || !empty($parentSections['warehouse'])
                || !in_array($parentType, ['general', 'piece_goods'], true)) {
                return $parentType;
            }
        }
        foreach ($blocks as $block) {
            if ((int)($block['id'] ?? 0) !== $childId) { continue; }
            $blockType = self::freightTypeFromBlock($block);
            $data = \App\Services\OfferBlockDataService::effectiveInstanceData($block);
            $stored = trim((string)($data['freight_type'] ?? ''));
            if (OfferBlockEditorRegistry::isFreightSpot($block) && $blockType !== null) { return $blockType; }
            if (in_array($blockType, ['ltl', 'ftl'], true)) { return $blockType; }
            if ($stored !== '') { return self::normalizeFreightType($stored); }
            if ($blockType !== null) { return $blockType; }
            if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) { return 'piece_goods'; }
            break;
        }
        $fallbackTypes = [];
        foreach ($blocks as $freightBlock) {
            $isSpot = OfferBlockEditorRegistry::isFreightSpot((array)$freightBlock);
            if (!$isSpot && !\App\Services\OfferBlockEditorRegistry::isFreightMatrix((array)$freightBlock)) { continue; }
            $type = self::freightTypeFromBlock((array)$freightBlock);
            if ($isSpot) {
                if ($type !== null) { $fallbackTypes[$type] = true; }
                continue;
            }
            $freightData = \App\Services\OfferBlockDataService::effectiveInstanceData((array)$freightBlock);
            $stored = trim((string)($freightData['freight_type'] ?? ''));
            if (!in_array($type, ['ltl', 'ftl'], true) && $stored !== '') {
                $type = self::normalizeFreightType($stored, 'piece_goods');
            }
            if ($type === null) { $type = 'piece_goods'; }
            $fallbackTypes[$type] = true;
        }
        if (count($fallbackTypes) === 1) {
            return (string)array_key_first($fallbackTypes);
        }
        return $parentType ?? 'general';
    }

    public static function recipientCountryForLogisticsChild(int $offerId, int $childId): string {
        if ($offerId <= 0) { return ''; }
        $blocks = self::blocksForOffer($offerId);
        if (!$blocks) { return self::recipientCountryForOffer($offerId); }
        $parent = self::parentForChild($blocks, $childId);
        if ($parent) {
            $sections = self::groupSections($blocks, $parent);
            foreach ((array)($sections['destination'] ?? []) as $destinationBlock) {
                $country = \App\Services\OfferDestinationService::recipientCountryFromData(\App\Services\OfferBlockDataService::effectiveInstanceData((array)$destinationBlock));
                if ($country !== '') { return $country; }
            }
            $spot = self::spotContext((array)($sections['freight'] ?? []));
            if ($spot['types']) { return count($spot['countries']) === 1 ? $spot['countries'][0] : ''; }
            if (OfferServiceGroupPolicy::isGroup($parent)) return ''; 
        }
        $spot = self::spotContext($blocks);
        if (!$parent && $spot['types']) { return count($spot['countries']) === 1 ? $spot['countries'][0] : ''; }
        return self::recipientCountryForOffer($offerId);
    }

    /** Actual transport rows only: an empty editor's default AT/LTL row is not context. */
    private static function spotContext(array $blocks): array {
        $types = [];
        $countries = [];
        foreach ($blocks as $block) {
            if (OfferBlockEditorRegistry::kind($block) === 'ftl_price_list') {
                $list = OfferBlockDataService::effectiveInstanceData($block)['ftl_price_list'] ?? [];
                foreach ($list['rows'] ?? [] as $row) { $types['ftl'] = true; $countries[$row['country']] = true; }
                continue;
            }
            if (!OfferBlockEditorRegistry::isFreightSpot($block)) { continue; }
            $data = OfferBlockDataService::effectiveInstanceData($block);
            foreach (OfferFreightSpotService::filterBusinessRows((array)($data['spot_rows'] ?? [])) as $row) {
                $type = ['ltl'=>'ltl', 'ftl'=>'ftl', 'piecegut'=>'piece_goods'][$row['spot_type'] ?? ''] ?? null;
                if ($type === null) { continue; }
                $types[$type] = true;
                $stops = $row['recipient_stops'] ?? [];
                if (!$stops) { $stops = [['country'=>$row['recipient_country'] ?? '']]; }
                foreach ($stops as $stop) {
                    $country = strtoupper(trim((string)($stop['country'] ?? '')));
                    if ($country !== '') { $countries[$country] = true; }
                }
            }
            foreach ((array)($data['spot_tours'] ?? []) as $tour) {
                // Dedicated vehicle tours use the FTL service catalog.
                $types['ftl'] = true;
                foreach ((array)($tour['unloading'] ?? []) as $stop) {
                    $country = strtoupper(trim((string)($stop['country'] ?? '')));
                    if ($country !== '') { $countries[$country] = true; }
                }
            }
        }
        return ['types'=>array_keys($types), 'countries'=>array_keys($countries)];
    }

    public static function selectedTransitServiceIdForLogisticsChild(int $offerId, int $childId): int {
        if ($offerId <= 0) { return 0; }
        $blocks = self::blocksForOffer($offerId);
        if (!$blocks) { return \App\Services\OfferServiceCatalogService::selectedTransitServiceIdForOffer($offerId); }
        $parent = self::parentForChild($blocks, $childId);
        if ($parent) {
            $sections = self::groupSections($blocks, $parent);
            foreach ((array)($sections['transit'] ?? []) as $transitBlock) {
                $selectedId = \App\Services\OfferServiceOptionsService::selectedServiceIdFromData(\App\Services\OfferBlockDataService::effectiveInstanceData((array)$transitBlock));
                if ($selectedId > 0) { return $selectedId; }
            }
        }
        return \App\Services\OfferServiceCatalogService::selectedTransitServiceIdForOffer($offerId);
    }

    /** @var array<int,array>|null Angebotsbausteine je Angebot, nur innerhalb von withOfferBlocksCached(). */
    private static ?array $blocksScope = null;

    /**
     * 30.11.2026 (PDF-Laufzeit, alle Mandanten): Innerhalb des übergebenen, rein lesenden Ablaufs wird blocksForOffer()
     * je Angebot nur einmal gelesen und aufbereitet. Außerhalb (Bearbeiten, Speichern) bleibt jeder Aufruf ungespeichert.
     */
    public static function withOfferBlocksCached(callable $fn): mixed {
        $outer = self::$blocksScope;
        self::$blocksScope = $outer ?? [];
        try { return $fn(); } finally { self::$blocksScope = $outer; }
    }

    public static function blocksForOffer(int $offerId): array {
        if ($offerId <= 0) { return []; }
        if (self::$blocksScope !== null && array_key_exists($offerId, self::$blocksScope)) { return self::$blocksScope[$offerId]; }
        $blocks = self::blocksForOfferUncached($offerId);
        if (self::$blocksScope !== null) { self::$blocksScope[$offerId] = $blocks; }
        return $blocks;
    }

    private static function blocksForOfferUncached(int $offerId): array {
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return []; }
            $stmt = $pdo->prepare('SELECT obi.*, ob.name AS library_name, ob.code AS library_code, ob.block_type, ob.config_json, ob.default_title AS library_default_title, ob.default_data_json, ob.default_text_align, ob.structure_area_key AS library_structure_area_key FROM offer_block_instances obi LEFT JOIN offer_blocks ob ON ob.id=obi.block_id WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 ORDER BY COALESCE(obi.document_sort_order, obi.sort_order), obi.sort_order, obi.id');
            $stmt->execute([':offer_id'=>$offerId]);
            return \App\Services\OfferBlockOrderingService::prepareInstances($stmt->fetchAll() ?: []);
        } catch (Throwable $e) { return []; }
    }

    public static function recipientCountryForFreightBlock(int $offerId, int $freightBlockInstanceId): string {
        if ($offerId <= 0 || $freightBlockInstanceId <= 0) { return self::recipientCountryForOffer($offerId); }
        $blocks = self::blocksForOffer($offerId);
        if (!$blocks) { return self::recipientCountryForOffer($offerId); }

        $explicit=self::parentForChild($blocks,$freightBlockInstanceId);
        if ($explicit && OfferServiceGroupPolicy::isGroup($explicit)) return self::recipientCountryForLogisticsChild($offerId,$freightBlockInstanceId);
        // 1) Explizite Logistikgruppe: der Frachtbaustein gehoert zu genau diesem Gesamtbaustein.
        foreach ($blocks as $candidateGroup) {
            if (!\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($candidateGroup)) { continue; }
            $selectedIds = self::selectedChildIds($candidateGroup);
            if (!isset($selectedIds[$freightBlockInstanceId])) { continue; }
            $sections = self::groupSections($blocks, $candidateGroup);
            foreach (($sections['destination'] ?? []) as $destinationBlock) {
                $country = \App\Services\OfferDestinationService::recipientCountryFromData(\App\Services\OfferBlockDataService::effectiveInstanceData($destinationBlock));
                if ($country !== '') { return $country; }
            }
        }

        // 2) Fallback bei alten Daten ohne explizite Auswahl: naechster vorangehender Logistikblock.
        $freightIndex = null;
        foreach ($blocks as $i => $block) {
            if ((int)($block['id'] ?? 0) === $freightBlockInstanceId) { $freightIndex = $i; break; }
        }
        if ($freightIndex !== null) {
            for ($i = $freightIndex; $i >= 0; $i--) {
                if (!\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($blocks[$i])) { continue; }
                $group = $blocks[$i];
                $sections = self::groupSections($blocks, $group);
                foreach (($sections['destination'] ?? []) as $destinationBlock) {
                    $destinationId = (int)($destinationBlock['id'] ?? 0);
                    $destinationIndex = null;
                    foreach ($blocks as $j => $b) { if ((int)($b['id'] ?? 0) === $destinationId) { $destinationIndex = $j; break; } }
                    if ($destinationIndex !== null && $destinationIndex <= $freightIndex) {
                        $country = \App\Services\OfferDestinationService::recipientCountryFromData(\App\Services\OfferBlockDataService::effectiveInstanceData($destinationBlock));
                        if ($country !== '') { return $country; }
                    }
                }
                break;
            }
        }

        return self::recipientCountryForOffer($offerId);
    }

    public static function filterFreightSetsByDestinationCountry(array $sets, string $recipientCountry): array {
        $recipientCountry = strtoupper(trim($recipientCountry));
        if ($recipientCountry === '') { return $sets; }
        $filtered = [];
        foreach ($sets as $set) {
            $country = strtoupper(trim((string)($set['country_code'] ?? '')));
            if ($country === '') { $country = 'AT'; }
            if (($set['tariff_basis'] ?? '') === FreightMatrixDestinationParser::BASIS) {
                $layout=json_decode((string)($set['parcel_country_layout'] ?? ''),true);
                $destinations=$layout['destinations'] ?? [];
                foreach ($destinations as $destination) {
                    $destinationCountry=strtoupper(trim((string)($destination['country_code'] ?? '')));
                    // A free destination label cannot be excluded by an inferred country.
                    if ($destinationCountry==='' || $destinationCountry===$recipientCountry) {$filtered[]=$set;break;}
                }
            } elseif (($set['tariff_basis'] ?? '') === FreightMatrixCountryParcelStorage::BASIS) {
                $layout=json_decode((string)($set['parcel_country_layout'] ?? ''),true);
                if (isset($layout['countries'][$recipientCountry])) { $filtered[]=$set; }
            } elseif ($country === $recipientCountry) { $filtered[] = $set; }
        }
        return $filtered;
    }

    public static function selectedChildIds(array $logisticsBlock): array {
        // v522: nur Legacy. Die Struktur-Engine ordnet Kinder regelbasiert zu.
        $data = \App\Services\OfferBlockDataService::effectiveInstanceData($logisticsBlock);
        $raw = $data['logistics_child_ids'] ?? [];
        if (!is_array($raw)) { $raw = []; }
        $ids = [];
        foreach ($raw as $id) { $id=(int)$id; if ($id>0) { $ids[$id]=true; } }
        return $ids;
    }

    public static function groupSections(array $blocks, array $logisticsBlock = []): array {
        if (OfferServiceGroupPolicy::isGroup($logisticsBlock)) {
            $sections=['destination'=>[], 'freight'=>[], 'transit'=>[], 'additional'=>[], 'surcharge'=>[], 'warehouse'=>[], 'payment'=>[], 'other'=>[]];
            foreach (self::pdfChildren($blocks,$logisticsBlock) as $child) {
                $key=match(OfferStructureService::area($child)) {
                    'road_destination'=>'destination', 'road_freight'=>'freight', 'road_transit'=>'transit',
                    'road_additional'=>'additional', 'road_surcharge'=>'surcharge', 'warehouse_logistics'=>'warehouse', default=>'other',
                };
                $sections[$key][]=$child;
            }
            return $sections;
        }
        $sections = ['destination'=>[], 'freight'=>[], 'transit'=>[], 'additional'=>[], 'surcharge'=>[], 'warehouse'=>[], 'payment'=>[], 'other'=>[]];
        $targetParentId = (int)($logisticsBlock['id'] ?? 0);

        // Wichtig bei mehreren Logistik-Überbausteinen:
        // Nicht mehr alle road_* Children global sammeln. Es zählen nur die Children
        // der konkreten sichtbaren Unit dieses einen Logistik-Blocks.
        if ($targetParentId > 0) {
            try {
                foreach (\App\Services\OfferStructureService::units($blocks) as $unit) {
                    $parent = $unit['parent'] ?? [];
                    if ((int)($parent['id'] ?? 0) !== $targetParentId) { continue; }

                    foreach (\App\Services\OfferStructureService::sortBlocks((array)($unit['children'] ?? [])) as $block) {
                        $area = \App\Services\OfferStructureService::area($block);
                        if ($area === 'road_destination') { $sections['destination'][] = $block; continue; }
                        if ($area === 'road_freight') { $sections['freight'][] = $block; continue; }
                        if ($area === 'road_transit') { $sections['transit'][] = $block; continue; }
                        if ($area === 'road_surcharge') { $sections['surcharge'][] = $block; continue; }
                        if ($area === 'road_additional') { $sections['additional'][] = $block; continue; }
                        if ($area === 'warehouse_logistics' || \App\Services\OfferBlockEditorRegistry::kind($block) === 'warehouse_logistics') { $sections['warehouse'][] = $block; continue; }
                        if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { continue; }
                        if (\App\Services\OfferStructureService::parentAreaForChild($area) === 'logistics_container' || (int)($block['service_group_id']??0)===$targetParentId) { $sections['other'][] = $block; continue; }
                    }
                    return $sections;
                }
            } catch (Throwable $e) {
                error_log('offer_logistics_group_sections unit lookup failed: '.$e->getMessage());
            }
        }

        // Legacy-Fallback: explizit gespeicherte logistics_child_ids verwenden.
        $selected = $targetParentId > 0 ? self::selectedChildIds($logisticsBlock) : [];
        if ($selected) {
            foreach (\App\Services\OfferStructureService::sortBlocks($blocks) as $block) {
                $id = (int)($block['id'] ?? 0);
                if ($id <= 0 || !isset($selected[$id])) { continue; }
                $area = \App\Services\OfferStructureService::area($block);
                if ($area === 'road_destination') { $sections['destination'][] = $block; continue; }
                if ($area === 'road_freight') { $sections['freight'][] = $block; continue; }
                if ($area === 'road_transit') { $sections['transit'][] = $block; continue; }
                if ($area === 'road_surcharge') { $sections['surcharge'][] = $block; continue; }
                        if ($area === 'road_additional') { $sections['additional'][] = $block; continue; }
                if ($area === 'warehouse_logistics' || \App\Services\OfferBlockEditorRegistry::kind($block) === 'warehouse_logistics') { $sections['warehouse'][] = $block; continue; }
                if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { continue; }
                if (\App\Services\OfferStructureService::parentAreaForChild($area) === 'logistics_container') { $sections['other'][] = $block; continue; }
            }
            return $sections;
        }

        // Letzter Fallback nur für alte Angebote ohne Logistik-Parent.
        // Bei konkretem Logistik-Block und mehreren Logistik-Blöcken darf dieser Fallback
        // nicht alle Children in den ersten Parent ziehen.
        $logisticsParentCount = 0;
        foreach ($blocks as $b) {
            if (\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($b)) { $logisticsParentCount++; }
        }
        if ($targetParentId > 0 && $logisticsParentCount > 1) {
            return $sections;
        }

        foreach (\App\Services\OfferStructureService::sortBlocks($blocks) as $block) {
            if (\App\Services\OfferStructureService::area($block) === 'road_container' || \App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block)) { continue; }
            $area = \App\Services\OfferStructureService::area($block);
            if ($area === 'road_destination') { $sections['destination'][] = $block; continue; }
            if ($area === 'road_freight') { $sections['freight'][] = $block; continue; }
            if ($area === 'road_transit') { $sections['transit'][] = $block; continue; }
            if ($area === 'road_surcharge') { $sections['surcharge'][] = $block; continue; }
                        if ($area === 'road_additional') { $sections['additional'][] = $block; continue; }
            if ($area === 'warehouse_logistics' || \App\Services\OfferBlockEditorRegistry::kind($block) === 'warehouse_logistics') { $sections['warehouse'][] = $block; continue; }
            if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { continue; }
            if (\App\Services\OfferStructureService::parentAreaForChild($area) === 'logistics_container') { $sections['other'][] = $block; continue; }
        }
        return $sections;
    }

    public static function pdfChildren(array $blocks, array $logisticsBlock = []): array {
        if (OfferServiceGroupPolicy::isGroup($logisticsBlock)) {
            foreach (OfferStructureService::units($blocks) as $unit) {
                if ((int)$unit['parent']['id'] === (int)$logisticsBlock['id']) {
                    return $unit['children'];
                }
            }
            return [];
        }
        /*
         * v574: PDF-Ausgabe exakt nach der kanonischen Structure-Unit rendern.
         * Der frühere Renderer gruppierte Children zuerst nach Typ (Destination/Fracht/Laufzeit/...) und
         * erzeugte daraus künstliche Abschnittstitel. Dadurch konnte ein Spot-Frachtkostenbaustein als
         * eigener Hauptpunkt erscheinen oder die Reihenfolge von Angebotsansicht und PDF abweichen.
         * Jetzt gilt: ein sichtbarer Child-Baustein = ein sichtbarer PDF-Unterpunkt, in exakt derselben
         * Reihenfolge und mit derselben Nummer wie in der Angebotsstruktur.
         */
        $targetParentId = (int)($logisticsBlock['id'] ?? 0);
        $children = [];

        if ($targetParentId > 0) {
            try {
                foreach (\App\Services\OfferStructureService::units($blocks) as $unit) {
                    $parent = (array)($unit['parent'] ?? []);
                    if ((int)($parent['id'] ?? 0) === $targetParentId) {
                        $children = (array)($unit['children'] ?? []);
                        // The unit already merges and centrally sorts legacy children and explicit drops.
                        if (OfferServiceGroupLayout::children($blocks,$targetParentId,true)) return $children;
                        $children = OfferManualOrder::rows(\App\Services\OfferStructureService::sortBlocks($children));
                        break;
                    }
                }
            } catch (Throwable $e) {
                error_log('offer_pdf_logistics_group_html unit lookup failed: '.$e->getMessage());
            }
        }

        // Legacy-Fallback nur für Altangebote ohne saubere Structure-Unit.
        if (!$children) {
            $sections = self::groupSections($blocks, $logisticsBlock);
            foreach (['destination','freight','transit','additional','surcharge','warehouse','payment','other'] as $key) {
                foreach ((array)($sections[$key] ?? []) as $child) { $children[] = $child; }
            }
            $children = OfferManualOrder::rows(\App\Services\OfferStructureService::sortBlocks($children));
        }

        // v1064: Sicherheitsnetz für bereits vorhandene Lagerlogistik-Instanzen.
        // Falls die Structure-Unit aus einem alten Lauf noch unvollständig ist, wird
        // warehouse_logistics anhand der kanonischen Struktur und Parent-Zuordnung ergänzt.
        $knownChildIds = [];
        foreach ($children as $knownChild) {
            $knownId = (int)($knownChild['id'] ?? 0);
            if ($knownId > 0) { $knownChildIds[$knownId] = true; }
        }
        foreach ($blocks as $candidate) {
            $candidateId = (int)($candidate['id'] ?? 0);
            if ($candidateId <= 0 || isset($knownChildIds[$candidateId])) { continue; }
            $candidateArea = \App\Services\OfferStructureService::area($candidate);
            if ($candidateArea !== 'warehouse_logistics' && \App\Services\OfferBlockEditorRegistry::kind($candidate) !== 'warehouse_logistics') { continue; }
            $candidateParentId = (int)($candidate['structure_parent_id'] ?? 0);
            $candidateNumber = trim((string)($candidate['display_number'] ?? ''));
            $parentNumber = trim((string)($logisticsBlock['display_number'] ?? ''));
            if ($candidateParentId === $targetParentId || ($candidateParentId === 0 && $parentNumber !== '' && str_starts_with($candidateNumber, $parentNumber.'.'))) {
                $children[] = $candidate;
                $knownChildIds[$candidateId] = true;
            }
        }
        $children = OfferManualOrder::rows(\App\Services\OfferStructureService::sortBlocks($children));
        $children = \App\Services\OfferBlockOrderingService::filterChildrenByParentNumber($children, $logisticsBlock);

        return $children;
    }

    public static function childTypeLabel(array $block): string {
        $area = \App\Services\OfferStructureService::area($block);
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        if ($area === 'logistics_payment_terms' || \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { return 'Zahlungsbedingungen'; }
        if ($area === 'road_destination' || \App\Services\OfferBlockEditorRegistry::isDestination($block)) { return 'Destination'; }
        if ($area === 'road_freight' || \App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) { return 'Frachtkosten'; }
        if (\App\Services\OfferBlockEditorRegistry::isFreightSpot($block)) { return 'Frachtkosten Spot'; }
        if ($area === 'road_transit' || \App\Services\OfferBlockEditorRegistry::isTransitTime($block)) { return 'Laufzeiten'; }
        if ($area === 'road_surcharge') { return 'Zuschläge'; }
        if ($area === 'road_additional' || \App\Services\OfferBlockEditorRegistry::isAdditionalServices($block)) { return 'Zusatzleistungen'; }
        if ($area === 'warehouse_logistics' || $kind === 'warehouse_logistics') { return 'Lagerlogistik'; }
        if ($area === 'intermodal_delivery' || $kind === 'intermodal_route') { return 'Intermodale Zustellung'; }
        $label = trim(\App\Services\OfferStructureService::childAreaLabel($area));
        if ($label !== '' && $label !== $area) { return $label; }
        return trim((string)($block['library_name'] ?? $block['title'] ?? 'Logistik-Baustein')) ?: 'Logistik-Baustein';
    }

    /** Structural eligibility only; actual PDF grouping uses concrete structure units. */
    public static function childIds(array $blocks): array {
        $ids = [];
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id <= 0) { continue; }
            if (\App\Services\OfferStructureService::parentAreaForChild(\App\Services\OfferStructureService::area($block)) === 'logistics_container') {
                $ids[$id] = true;
            }
        }
        return $ids;
    }
}
