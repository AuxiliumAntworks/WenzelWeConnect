<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/** Sichtbare Nummern, Vorlagennummerierung und historische Nummerierungsregeln. */
final class OfferBlockNumberingService
{
    public static function sortKey(mixed $displayNumber): string {
        $number = trim((string)$displayNumber);
        if ($number === '') {
            // Ohne Nummerierung erst nach nummerierten Bausteinen sortieren.
            return '999999999';
        }

        // v445: Hierarchische Nummern müssen natürlich sortieren:
        // 3 vor 3.1 vor 3.2 vor 4. Die alte Key-Logik sortierte wegen des
        // Trennzeichens 3.1 vor 3. Das hat die Angebotsdetailseite und
        // "Nummerierung setzen" durcheinandergebracht.
        if (preg_match('/^\d+(?:\.\d+)*$/u', $number)) {
            $parts = array_map(static fn($part) => str_pad((string)((int)$part), 6, '0', STR_PAD_LEFT), explode('.', $number));
            // Sentinel sorgt dafür, dass die Hauptnummer vor ihren Unterpunkten steht.
            // Beispiel: 3 => n.000003.000000, 3.1 => n.000003.000001.000000.
            $parts[] = '000000';
            return 'n.' . implode('.', $parts) . '|' . mb_strtolower($number, 'UTF-8');
        }

        if (preg_match_all('/\d+|[^\d\s\.\-\_\/]+/u', $number, $matches)) {
            $parts = [];
            foreach ($matches[0] as $part) {
                if (preg_match('/^\d+$/', $part)) {
                    $parts[] = str_pad((string)((int)$part), 6, '0', STR_PAD_LEFT);
                } else {
                    $parts[] = 'z' . mb_strtolower($part, 'UTF-8');
                }
            }
            return 'x.' . implode('.', $parts) . '|' . mb_strtolower($number, 'UTF-8');
        }
        return '999999998|' . mb_strtolower($number, 'UTF-8');
    }

    public static function parts(mixed $displayNumber): array {
        $raw = trim((string)$displayNumber);
        if ($raw === '') {
            return ['raw' => '', 'main' => null, 'sub' => null, 'has_sub' => false, 'is_numeric' => false];
        }
        if (preg_match('/^(\d+)(?:\.(\d+))?/u', $raw, $m)) {
            return [
                'raw' => $raw,
                'main' => (int)$m[1],
                'sub' => isset($m[2]) && $m[2] !== '' ? (int)$m[2] : null,
                'has_sub' => isset($m[2]) && $m[2] !== '',
                'is_numeric' => true,
            ];
        }
        return ['raw' => $raw, 'main' => null, 'sub' => null, 'has_sub' => false, 'is_numeric' => false];
    }

    public static function renumberPreservingMain(array $blocks): array {
        $decorated = [];
        foreach ($blocks as $idx => $block) {
            $parts = self::parts($block['display_number'] ?? '');
            $block['_number_parts'] = $parts;
            $block['_original_index'] = $idx;
            $decorated[] = $block;
        }

        usort($decorated, function(array $a, array $b): int {
            return OfferBlockOrderingService::compareInstances($a, $b);
        });

        $subGroups = [];
        $result = [];
        foreach ($decorated as $block) {
            $parts = $block['_number_parts'];
            if (($parts['is_numeric'] ?? false) && ($parts['has_sub'] ?? false) && $parts['main'] !== null) {
                $subGroups[(string)$parts['main']][] = $block;
            } else {
                $result[(int)$block['id']] = $block['display_number'] !== null && trim((string)$block['display_number']) !== ''
                    ? trim((string)$block['display_number'])
                    : '';
            }
        }

        foreach ($subGroups as $main => $groupBlocks) {
            usort($groupBlocks, function(array $a, array $b): int {
                $pa = $a['_number_parts'];
                $pb = $b['_number_parts'];
                $subA = (int)($pa['sub'] ?? 0);
                $subB = (int)($pb['sub'] ?? 0);
                if ($subA !== $subB) { return $subA <=> $subB; }

                $sortA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
                $sortB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
                if ($sortA !== $sortB) { return $sortA <=> $sortB; }

                $fallbackA = (int)($a['sort_order'] ?? 100);
                $fallbackB = (int)($b['sort_order'] ?? 100);
                if ($fallbackA !== $fallbackB) { return $fallbackA <=> $fallbackB; }

                return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
            });

            $subNumber = 1;
            foreach ($groupBlocks as $block) {
                $result[(int)$block['id']] = $main . '.' . $subNumber;
                $subNumber++;
            }
        }

        return $result;
    }

    public static function groupPrefix(mixed $prefix): string {
        $prefix = trim((string)$prefix);
        if ($prefix === '') { return ''; }
        if (preg_match('/^(\d+(?:\.\d+)*)/u', $prefix, $m)) {
            return $m[1];
        }
        return $prefix;
    }

    /**
     * Ohne sichtbare Nummer und ohne Zählung (Nutzerauftrag 10.11.2026: Zwischenblatt).
     * Anders als isExempt() verschiebt das Zwischenblatt nicht in den Deckblattbereich.
     */
    public static function isUnnumbered(array $block): bool {
        return self::isExempt($block) || OfferBlockEditorRegistry::isInterleaf($block);
    }

    public static function isExempt(array $block): bool {
        // v498: robust gegen unterschiedliche SELECT-Aliase.
        // In manchen Kontexten liegt der Code als block_code, library_code oder code vor.
        // Deckblatt/Einleitung duerfen nie in die sichtbare Angebotsnummerierung fallen.
        $code = trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? ''));
        $group = trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? ''));
        $type = trim((string)($block['block_type'] ?? $block['library_block_type'] ?? ''));
        $titleParts = [
            (string)($block['library_name'] ?? ''),
            (string)($block['name'] ?? ''),
            (string)($block['title'] ?? ''),
            (string)($block['default_title'] ?? ''),
            (string)($block['library_default_title'] ?? ''),
        ];
        $name = mb_strtolower(trim(implode(' ', array_filter($titleParts))), 'UTF-8');

        // Deckblatt und Einleitung zählen nicht in die fachliche Nummerierung.
        // Sie erhalten im Angebot keine sichtbare Nummer und duerfen den Startwert
        // der nachfolgenden Bausteine nicht verschieben.
        if (in_array($code, ['cover.customer', 'intro.signature'], true)) { return true; }
        if (in_array($group, ['cover', 'intro'], true)) { return true; }
        if (in_array($type, ['cover', 'cover_text', 'intro', 'intro_text'], true)) { return true; }
        if (str_contains($name, 'deckblatt') || str_contains($name, 'einleitung')) { return true; }
        return false;
    }

    public static function groupSortRank(array $block): int {
        $group = trim((string)($block['resolved_group_code'] ?? $block['group_code'] ?? $block['library_group_code'] ?? ''));
        $prefix = self::groupPrefix($block['group_default_number_prefix'] ?? $block['default_number_prefix'] ?? '');
        if (preg_match('/^\d+$/', $prefix)) {
            $rank = (int)$prefix * 1000;
        } else {
            $rank = ((int)($block['group_sort_order'] ?? 999999)) * 1000;
        }

        // Destinationen müssen in der fachlichen Reihenfolge unmittelbar vor
        // Frachtkosten liegen, weil diese Bausteine praktisch immer als Paket gelesen
        // werden. Die eigentliche Paarung erfolgt weiterhin über die Reihenfolge im
        // Angebot; hier wird nur verhindert, dass Frachtkosten vor Destinationen landen.
        if (in_array($group, ['destinationen', 'destinations', 'route_destinations'], true)) {
            return min($rank, 3000) - 100;
        }
        if (in_array($group, ['freight_costs', 'freight', 'frachtkosten'], true)) {
            return max($rank, 3000);
        }
        return $rank;
    }

    public static function renumberByGroupPrefix(array $blocks): array {
        /*
         * Neue sichtbare Angebotsnummerierung:
         * - Deckblatt und Einleitung erhalten KEINE sichtbare Nummer.
         * - Alle weiteren Bausteine werden lückenlos fortlaufend nummeriert: 1, 2, 3, ...
         * - Legacy-Funktion: Die Reihenfolge ergibt sich aus Kategorie + Angebotsreihenfolge.
     *   Die produktive Struktur-/Nummerierungslogik verwendet offer_structure_rules.
         * - Destinationen werden fachlich vor Frachtkosten gereiht.
         */
        $numbered = [];
        $result = [];

        foreach ($blocks as $idx => $block) {
            $resolvedGroupCode = trim((string)($block['resolved_group_code'] ?? $block['group_code'] ?? $block['library_group_code'] ?? ''));
            $block['_resolved_group_code'] = $resolvedGroupCode;
            $block['_original_index'] = $idx;

            if (self::isUnnumbered($block)) {
                $result[(int)$block['id']] = '';
                continue;
            }
            $block['_number_rank'] = self::groupSortRank($block);
            $numbered[] = $block;
        }

        usort($numbered, function(array $a, array $b): int {
            $rankA = (int)($a['_number_rank'] ?? 999999000);
            $rankB = (int)($b['_number_rank'] ?? 999999000);
            if ($rankA !== $rankB) { return $rankA <=> $rankB; }

            $groupSortA = (int)($a['group_sort_order'] ?? 999999);
            $groupSortB = (int)($b['group_sort_order'] ?? 999999);
            if ($groupSortA !== $groupSortB) { return $groupSortA <=> $groupSortB; }

            $sortA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
            $sortB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
            if ($sortA !== $sortB) { return $sortA <=> $sortB; }

            $fallbackA = (int)($a['sort_order'] ?? 100);
            $fallbackB = (int)($b['sort_order'] ?? 100);
            if ($fallbackA !== $fallbackB) { return $fallbackA <=> $fallbackB; }

            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });

        $visibleNumber = 1;
        foreach ($numbered as $block) {
            $result[(int)$block['id']] = (string)$visibleNumber;
            $visibleNumber++;
        }

        return $result;
    }

    public static function templateNumberMap(array $blocks): array {
        $map = [];
        $structureRulesByArea = [];
        foreach (OfferBlockOrderingService::templateStructureRules() as $rule) {
            $ruleArea = trim((string)($rule['area_key'] ?? ''));
            if ($ruleArea !== '') { $structureRulesByArea[$ruleArea] = $rule; }
        }

        foreach (OfferBlockOrderingService::sortTemplates($blocks) as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id <= 0) { continue; }
            $area = OfferStructureService::area($block);
            if ($area === 'front') {
                $map[$id] = ['number'=>'—', 'is_child'=>false, 'parent_label'=>''];
                continue;
            }
            $areaRule = $structureRulesByArea[$area] ?? [];
            $parentArea = trim((string)($areaRule['parent_key'] ?? ''));
            $number = (int)($areaRule['numbering_enabled'] ?? 1) === 1
                ? (string)((int)($areaRule['sort_order'] ?? 0))
                : '';
            if ($parentArea !== '') {
                $map[$id] = [
                    'number'=>$number,
                    'is_child'=>true,
                    'parent_label'=>(string)(($structureRulesByArea[$parentArea]['label'] ?? '') ?: $parentArea),
                ];
                continue;
            }

            $map[$id] = ['number'=>$number, 'is_child'=>false, 'parent_label'=>''];
        }
        return $map;
    }

    public static function contactGroupNumberMap(array $blocks): array {
        return OfferStructureService::adminNumberMapForSuperblock($blocks, 'contact_container');
    }

    public static function logisticsGroupNumberMap(array $blocks): array {
        // Logistik-Children sind immer genau eine Hierarchieebene unter dem Überbaustein.
        // Keine künstliche dritte Ebene wie 1.4.1 / 1.4.2: Jeder tatsächlich geladene
        // Subbaustein erhält fortlaufend 1.1, 1.2, 1.3 ... entsprechend der gespeicherten Reihenfolge.
        return OfferStructureService::adminNumberMapForSuperblock($blocks, 'logistics_container');
    }

    /**
     * Nummer je Bausteininstanz wie in der Spalte „Nr.“ der Angebotsbausteine (offers/show.php);
     * Nutzerauftrag 12.11.2026: dieselbe Nummer in der Angebotsprüfung. Unnummerierte Bausteine liefern ''.
     * @return array<int,string>
     */
    public static function overviewNumbers(array $blocks): array {
        $logistics = self::logisticsGroupNumberMap($blocks);
        $contact = self::contactGroupNumberMap($blocks);
        $result = [];
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id <= 0) { continue; }
            $number = self::isUnnumbered($block) ? '' : trim((string)($block['display_number'] ?? ''));
            if (isset($logistics[$id])) { $number = (string)$logistics[$id]['number']; }
            elseif (isset($contact[$id])) { $number = (string)$contact[$id]['number']; }
            $result[$id] = $number === '—' ? '' : $number;
        }
        return $result;
    }

    public static function legacyLogisticsChildIds(array $blocks): array {
        $lookup = [];
        foreach ($blocks as $block) {
            if (!\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($block)) { continue; }
            foreach (OfferLogisticsContextService::selectedChildIds($block) as $childId => $_) {
                $childId = (int)$childId;
                if ($childId > 0) { $lookup[$childId] = true; }
            }
        }
        return $lookup;
    }

    public static function renumberLegacyInstances(array $blocks): array {
        $logisticsChildIds = self::legacyLogisticsChildIds($blocks);
        $contactChildIds = function_exists('offer_contact_child_id_lookup_for_blocks') ? offer_contact_child_id_lookup_for_blocks($blocks) : [];
        $topLevel = [];
        foreach ($blocks as $idx => $block) {
            $block['_original_index'] = $idx;
            $id = (int)($block['id'] ?? 0);
            if ($id > 0 && (isset($logisticsChildIds[$id]) || isset($contactChildIds[$id]))) { continue; }
            $topLevel[] = $block;
        }

        // v446: "Nummerierung setzen" muss Luecken in bestehenden Hauptnummern
        // schliessen, ohne die fachliche Startnummer kuenstlich auf 1 zu setzen.
        // Beispiel im Angebot: 3, 4, 9 => 3, 4, 5. Deshalb wird fuer die
        // Reihenfolge zuerst die aktuelle sichtbare Hauptnummer verwendet; die
        // erste vorhandene Hauptnummer bleibt als Startwert erhalten.
        $startNumber = null;
        foreach ($topLevel as $block) {
            if (self::isUnnumbered($block)) { continue; }
            $rawNumber = trim((string)($block['display_number'] ?? ''));
            if (preg_match('/^(\d+)(?:\.\d+)*$/', $rawNumber, $m)) {
                $main = (int)$m[1];
                if ($main > 0 && ($startNumber === null || $main < $startNumber)) { $startNumber = $main; }
            }
        }
        if ($startNumber === null || $startNumber <= 0) { $startNumber = 1; }

        usort($topLevel, function(array $a, array $b): int {
            $numA = trim((string)($a['display_number'] ?? ''));
            $numB = trim((string)($b['display_number'] ?? ''));
            $hasA = preg_match('/^\d+(?:\.\d+)*$/', $numA) === 1;
            $hasB = preg_match('/^\d+(?:\.\d+)*$/', $numB) === 1;
            if ($hasA || $hasB) {
                if ($hasA !== $hasB) { return $hasA ? -1 : 1; }
                $cmp = strcmp(self::sortKey($numA), self::sortKey($numB));
                if ($cmp !== 0) { return $cmp; }
            }

            $docA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
            $docB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
            if ($docA !== $docB) { return $docA <=> $docB; }

            $cmp = strcmp(OfferBlockOrderingService::standardNumberSortKey($a), OfferBlockOrderingService::standardNumberSortKey($b));
            if ($cmp !== 0) { return $cmp; }

            $groupSortA = (int)($a['group_sort_order'] ?? 999999);
            $groupSortB = (int)($b['group_sort_order'] ?? 999999);
            if ($groupSortA !== $groupSortB) { return $groupSortA <=> $groupSortB; }
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });

        $result = [];
        $visible = (int)$startNumber;
        foreach ($topLevel as $block) {
            $id = (int)($block['id'] ?? 0);
            if (self::isUnnumbered($block)) {
                $result[$id] = '';
            } else {
                $result[$id] = (string)$visible;
                $visible++;
            }
        }

        $labels = ['destination'=>'Destinationen', 'freight'=>'Frachtkosten', 'transit'=>'Laufzeiten', 'additional'=>'Zusatzleistungen', 'warehouse'=>'Lagerlogistik', 'payment'=>'Zahlungsbedingungen', 'other'=>'Weitere Logistik-Leistungen'];
        foreach ($topLevel as $parent) {
            if (!\App\Services\OfferBlockEditorRegistry::isLogisticsGroup($parent)) { continue; }
            $parentId = (int)($parent['id'] ?? 0);
            $parentNumber = trim((string)($result[$parentId] ?? ''));
            if ($parentNumber === '') { continue; }
            $sections = OfferLogisticsContextService::groupSections($blocks, $parent);
            $sectionNo = 1;
            foreach ($labels as $key => $_label) {
                if (empty($sections[$key])) { continue; }
                $sectionNumber = $parentNumber . '.' . $sectionNo;
                $sectionNo++;
                $sameSectionCount = count($sections[$key]);
                $sameSectionIndex = 1;
                foreach ($sections[$key] as $child) {
                    $childId = (int)($child['id'] ?? 0);
                    if ($childId <= 0) { continue; }
                    $result[$childId] = $sameSectionCount > 1 ? $sectionNumber . '.' . $sameSectionIndex : $sectionNumber;
                    $sameSectionIndex++;
                }
            }
        }

        $contactLabels = ['company'=>'Unternehmen', 'persons'=>'Ansprechpartner', 'booking'=>'Auftragskontakt'];
        foreach ($topLevel as $parent) {
            if (!\App\Services\OfferContactBlockService::isGroup($parent)) { continue; }
            $parentId = (int)($parent['id'] ?? 0);
            $parentNumber = trim((string)($result[$parentId] ?? ''));
            if ($parentNumber === '') { continue; }
            $sections = \App\Services\OfferContactBlockService::groupSections($blocks, $parent);
            $sectionNo = 1;
            foreach ($contactLabels as $key => $_label) {
                if (empty($sections[$key])) { continue; }
                $sectionNumber = $parentNumber . '.' . $sectionNo;
                $sectionNo++;
                $sameSectionCount = count($sections[$key]);
                $sameSectionIndex = 1;
                foreach ($sections[$key] as $child) {
                    $childId = (int)($child['id'] ?? 0);
                    if ($childId <= 0) { continue; }
                    $result[$childId] = $sameSectionCount > 1 ? $sectionNumber . '.' . $sameSectionIndex : $sectionNumber;
                    $sameSectionIndex++;
                }
            }
        }

        // Sicherheitsnetz: nicht zugeordnete Bausteine, die nicht Top-Level waren, behalten eine verwertbare Nummer.
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id > 0 && !array_key_exists($id, $result)) {
                $result[$id] = trim((string)($block['display_number'] ?? ''));
            }
        }
        return $result;
    }

    public static function visibleNumbers(array $blocks, ?OfferStructureLayout $layout = null): array {
        /*
         * v573: Die Nummerierung wird nicht mehr aus alten display_number-Werten
         * oder Legacy-Listen wie logistics_child_ids abgeleitet, sondern aus den
         * finalen Structure-Units. Damit verwenden Adminansicht und PDF exakt
         * dieselbe Parent-Child-Liste. Besonders wichtig: Zusatzleistungen sind
         * ein Logistik-Child, Mehrkosten/Zuschläge bleiben Hauptpunkte.
         */
        if (!$blocks) { return []; }

        $units = $layout !== null ? $layout->units($blocks) : OfferStructureService::units($blocks);
        if (!$units) {
            $result = [];
            $visible = 1;
            foreach ($blocks as $block) {
                $id = (int)($block['id'] ?? 0);
                if ($id <= 0) { continue; }
                if (self::isUnnumbered($block)) {
                    $result[$id] = '';
                } else {
                    $result[$id] = (string)$visible++;
                }
            }
            return $result;
        }

        $result = [];
        $visible = 1;

        foreach ($units as $unit) {
            $parent = (array)($unit['parent'] ?? []);
            $parentId = (int)($parent['id'] ?? 0);
            if ($parentId <= 0) { continue; }

            $isExempt = self::isUnnumbered($parent);
            if ($isExempt) {
                $result[$parentId] = '';
                continue;
            }

            $parentNumber = (string)$visible++;
            $result[$parentId] = $parentNumber;

            $childNo = 1;
            foreach ((array)($unit['children'] ?? []) as $child) {
                $childId = (int)($child['id'] ?? 0);
                if ($childId <= 0) { continue; }
                $result[$childId] = $parentNumber.'.'.$childNo;
                $childNo++;
            }
        }

        // Sicherheitsnetz: Nicht verwendete aktive Bausteine sichtbar lassen und
        // lueckenlos als Hauptpunkte fortsetzen. Das darf nur fuer nicht erkannte
        // Sonderfaelle greifen, nicht fuer normale Logistik-/Kontakt-Children.
        foreach ($blocks as $block) {
            $id = (int)($block['id'] ?? 0);
            if ($id <= 0 || array_key_exists($id, $result)) { continue; }
            if (($layout !== null ? $layout->area($block) : OfferStructureService::area($block)) === 'road_additional') {
                // Kein eigener Hauptpunkt für Zusatzleistungen.
                $result[$id] = '';
            } elseif (self::isUnnumbered($block)) {
                $result[$id] = '';
            } else {
                $result[$id] = (string)$visible++;
            }
        }

        return $result;
    }

    public static function renumberTemplates(array $blocks): array {
        $ordered = [];
        foreach ($blocks as $idx => $block) {
            $block['_original_index'] = $idx;
            $ordered[] = $block;
        }
        usort($ordered, function(array $a, array $b): int {
            $cmp = strcmp(OfferBlockOrderingService::standardNumberSortKey($a), OfferBlockOrderingService::standardNumberSortKey($b));
            if ($cmp !== 0) { return $cmp; }
            $groupSortA = (int)($a['group_sort_order'] ?? 999999);
            $groupSortB = (int)($b['group_sort_order'] ?? 999999);
            if ($groupSortA !== $groupSortB) { return $groupSortA <=> $groupSortB; }
            $sortA = (int)($a['sort_order'] ?? 100);
            $sortB = (int)($b['sort_order'] ?? 100);
            if ($sortA !== $sortB) { return $sortA <=> $sortB; }
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });

        $result = [];
        $visible = 1;
        foreach ($ordered as $block) {
            if (self::isUnnumbered($block)) {
                $result[(int)$block['id']] = '0';
            } else {
                $result[(int)$block['id']] = (string)$visible;
                $visible++;
            }
        }
        return $result;
    }

    public static function renumberFromTemplateOrder(array $blocks): array {
        $ordered = [];
        foreach ($blocks as $idx => $block) {
            $block['_original_index'] = $idx;
            $ordered[] = $block;
        }
        usort($ordered, function(array $a, array $b): int {
            $cmp = strcmp(OfferBlockOrderingService::standardNumberSortKey($a), OfferBlockOrderingService::standardNumberSortKey($b));
            if ($cmp !== 0) { return $cmp; }
            $groupSortA = (int)($a['group_sort_order'] ?? 999999);
            $groupSortB = (int)($b['group_sort_order'] ?? 999999);
            if ($groupSortA !== $groupSortB) { return $groupSortA <=> $groupSortB; }
            $docA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
            $docB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
            if ($docA !== $docB) { return $docA <=> $docB; }
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });
        $result = [];
        $visible = 1;
        foreach ($ordered as $block) {
            if (self::isUnnumbered($block)) {
                $result[(int)$block['id']] = '';
            } else {
                $result[(int)$block['id']] = (string)$visible;
                $visible++;
            }
        }
        return $result;
    }

    public static function renumberOffer(PDO $pdo, int $offerId, ?int $userId): int {
        if (!\App\Services\OfferBlockReadinessService::blocks($pdo) || !\App\Services\OfferBlockReadinessService::editor($pdo)) {
            return 0;
        }
        $stmt = $pdo->prepare('SELECT
                obi.id,
                obi.block_id,
                obi.title,
                obi.content,
                obi.data_json,
                obi.display_number,
                obi.document_sort_order,
                obi.sort_order,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS group_code,
                COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS resolved_group_code,
                COALESCE(gi.default_number_prefix, gb.default_number_prefix) AS group_default_number_prefix,
                COALESCE(gi.sort_order, gb.sort_order) AS group_sort_order,
                ob.code AS library_code,
                ob.code AS block_code,
                ob.default_display_number AS library_default_display_number,
                ob.default_data_json AS library_default_data_json,
                ob.default_text_align,
                ob.config_json,
                ob.block_type,
                ob.name AS library_name
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            LEFT JOIN offer_block_groups gi ON gi.code=NULLIF(obi.group_code, "")
            LEFT JOIN offer_block_groups gb ON gb.code=NULLIF(ob.group_code, "")
            WHERE obi.offer_id=:offer_id AND obi.is_enabled=1');
        $stmt->execute([':offer_id' => $offerId]);
        $blocks = $stmt->fetchAll();
        if (!$blocks) { return 0; }

        $hasDisplayNumber = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'display_number');
        $hasDocumentSort = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'document_sort_order');
        $hasSortOrder = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'sort_order');
        $hasGroupCode = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'group_code');

        $newDisplayNumbers = self::visibleNumbers($blocks);
        $orderedBlocks = OfferBlockOrderingService::sortInstances(array_map(static function(array $block) use ($newDisplayNumbers): array {
                $id = (int)($block['id'] ?? 0);
                if (isset($newDisplayNumbers[$id])) { $block['display_number'] = $newDisplayNumbers[$id]; }
                return $block;
            }, $blocks));

        $position = 1;
        foreach ($orderedBlocks as $block) {
            $set = ['updated_by=:updated_by', 'updated_at=NOW()'];
            $params = [
                ':updated_by' => $userId,
                ':id' => (int)$block['id'],
                ':offer_id' => $offerId,
            ];
            if ($hasGroupCode) {
                $set[] = 'group_code=:group_code';
                $params[':group_code'] = trim((string)($block['resolved_group_code'] ?? $block['group_code'] ?? '')) ?: null;
            }
            if ($hasDisplayNumber) {
                $set[] = 'display_number=:display_number';
                $params[':display_number'] = (string)($newDisplayNumbers[(int)$block['id']] ?? trim((string)($block['display_number'] ?? '')));
            }
            if ($hasDocumentSort) {
                $set[] = 'document_sort_order=:document_sort_order';
                $params[':document_sort_order'] = $position * 10;
            }
            if ($hasSortOrder) {
                $set[] = 'sort_order=:sort_order';
                $params[':sort_order'] = $position * 10;
            }
            $upd = $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $set).' WHERE id=:id AND offer_id=:offer_id');
            $upd->execute($params);
            $position++;
        }
        return count($blocks);
    }
}
