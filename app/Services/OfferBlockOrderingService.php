<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/** Gemeinsame Reihenfolge für Angebotsansicht, PDF und Bausteinvorlagen. */
final class OfferBlockOrderingService
{
    /** Sortieranker eines Zwischenblatts ohne folgenden Hauptpunkt; liegt hinter jeder sichtbaren Nummer. */
    public const INTERLEAF_END_ANCHOR = '999999';

    public static function sortWithNumbers(array $blocks, array $numbers): array {
        usort($blocks, function(array $a, array $b) use ($numbers): int {
            $numA = $numbers[(int)($a['id'] ?? 0)] ?? ($a['display_number'] ?? '');
            $numB = $numbers[(int)($b['id'] ?? 0)] ?? ($b['display_number'] ?? '');
            $exemptA = trim((string)$numA) === '' && OfferBlockNumberingService::isExempt($a);
            $exemptB = trim((string)$numB) === '' && OfferBlockNumberingService::isExempt($b);
            if ($exemptA !== $exemptB) { return $exemptA ? -1 : 1; }

            $numberCompare = strcmp(OfferBlockNumberingService::sortKey($numA), OfferBlockNumberingService::sortKey($numB));
            if ($numberCompare !== 0) { return $numberCompare; }
            $sortA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
            $sortB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
            if ($sortA !== $sortB) { return $sortA <=> $sortB; }
            return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
        });
        return $blocks;
    }

    public static function compareInstances(array $a, array $b): int {
        $numberCompare = strcmp(
            OfferBlockNumberingService::sortKey($a['display_number'] ?? ''),
            OfferBlockNumberingService::sortKey($b['display_number'] ?? '')
        );
        if ($numberCompare !== 0) { return $numberCompare; }

        $sortA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
        $sortB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
        if ($sortA !== $sortB) { return $sortA <=> $sortB; }

        $fallbackA = (int)($a['sort_order'] ?? 100);
        $fallbackB = (int)($b['sort_order'] ?? 100);
        if ($fallbackA !== $fallbackB) { return $fallbackA <=> $fallbackB; }

        return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
    }

    public static function templateStructureRules(): array {
        try {
            $pdo = Database::pdo();
            OfferStructureService::rulesSchemaEnsure($pdo);
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_structure_rules')) {
                $stmt = $pdo->query('SELECT area_key,label,COALESCE(parent_key,"") AS parent_key,sort_order,numbering_enabled,is_superblock,is_active FROM offer_structure_rules ORDER BY sort_order,id');
                $rules = $stmt ? ($stmt->fetchAll() ?: []) : [];
                if ($rules) { return $rules; }
            }
        } catch (Throwable $e) {
            error_log('Offer block template structure rules failed: '.$e->getMessage());
        }
        return array_values(OfferStructureService::rules());
    }

    public static function templateStructureOrderMap(?array $rules = null): array {
        $rules ??= self::templateStructureRules();
        $main = [];
        $children = [];
        foreach ($rules as $areaKey=>$rule) {
            $area = trim((string)($rule['area_key'] ?? $areaKey));
            if ($area === '') { continue; }
            $parent = trim((string)($rule['parent_key'] ?? ''));
            if ($parent === '') { $main[] = $area; }
            else { $children[$parent][] = $area; }
        }

        $ordered = [];
        foreach ($main as $area) {
            $ordered[] = $area;
            foreach (($children[$area] ?? []) as $childArea) { $ordered[] = $childArea; }
            unset($children[$area]);
        }
        foreach ($children as $orphanAreas) {
            foreach ($orphanAreas as $area) { $ordered[] = $area; }
        }

        $map = [];
        foreach ($ordered as $index=>$area) { $map[$area] = $index; }
        return $map;
    }

    public static function compareTemplates(array $a, array $b, ?array $orderMap = null, ?OfferStructureLayout $layout = null): int {
        // Exakt dieselbe Haupt-/Unterbereichsreihenfolge wie in
        // /system/settings/offer-structure verwenden.
        $orderMap ??= self::templateStructureOrderMap();
        $areaA = $layout !== null ? $layout->area($a) : OfferStructureService::area($a);
        $areaB = $layout !== null ? $layout->area($b) : OfferStructureService::area($b);
        $rankA = (int)($orderMap[$areaA] ?? 999999);
        $rankB = (int)($orderMap[$areaB] ?? 999999);
        if ($rankA !== $rankB) { return $rankA <=> $rankB; }

        $sortA = (int)($a['sort_order'] ?? 100);
        $sortB = (int)($b['sort_order'] ?? 100);
        if ($sortA !== $sortB) { return $sortA <=> $sortB; }

        return (int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0);
    }

    public static function sortTemplates(array $blocks, ?array $rules = null, ?OfferStructureLayout $layout = null): array {
        $orderMap = self::templateStructureOrderMap($rules);
        usort($blocks, static fn(array $a,array $b): int => self::compareTemplates($a,$b,$orderMap,$layout));
        return $blocks;
    }

    public static function normalizeTemplateItems(PDO $pdo, int $templateId): void {
        if ($templateId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_template_items')) { return; }
        $stmt = $pdo->prepare('SELECT b.* FROM offer_block_template_items i JOIN offer_blocks b ON b.id=i.block_id WHERE i.template_id=:id AND b.is_active=1');
        $stmt->execute([':id'=>$templateId]);
        $blocks = self::sortTemplates($stmt->fetchAll() ?: []);
        if (!$blocks || !\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_template_items', 'sort_order')) { return; }
        $upd = $pdo->prepare('UPDATE offer_block_template_items SET sort_order=:sort_order WHERE template_id=:template_id AND block_id=:block_id');
        $sort = 10;
        foreach ($blocks as $block) {
            $upd->execute([':sort_order'=>$sort, ':template_id'=>$templateId, ':block_id'=>(int)$block['id']]);
            $sort += 10;
        }
    }

    public static function normalizeAllTemplates(PDO $pdo): void {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_template_sets') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_template_items')) { return; }
        try {
            $ids = $pdo->query('SELECT id FROM offer_block_template_sets')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($ids as $id) { self::normalizeTemplateItems($pdo, (int)$id); }
        } catch (Throwable $e) {
            error_log('template order normalization failed: '.$e->getMessage());
        }
    }

    public static function sortInstances(array $blocks, ?OfferStructureLayout $layout = null): array {
        if (OfferServiceGroupLayout::hasGroups($blocks)) {
            $layout ??= new OfferStructureLayout(OfferStructureService::rules());
            $numbers=OfferBlockNumberingService::visibleNumbers($blocks,$layout);
            $ordered=OfferServiceGroupLayout::flatten($layout->units($blocks));
            foreach ($ordered as &$block) $block['display_number']=$numbers[(int)$block['id']]??'';
            unset($block);
            return $ordered;
        }
        $logisticsMap = $layout !== null ? OfferStructureService::adminNumberMapForSuperblock($blocks, 'logistics_container', $layout) : OfferBlockNumberingService::logisticsGroupNumberMap($blocks);
        $contactMap = $layout !== null ? OfferStructureService::adminNumberMapForSuperblock($blocks, 'contact_container', $layout) : OfferBlockNumberingService::contactGroupNumberMap($blocks);
        $groupMap = $logisticsMap + $contactMap;
        $interleafAnchors = self::interleafAnchors($blocks, $layout);
        usort($blocks, function(array $a, array $b) use ($groupMap, $interleafAnchors): int {
            $idA = (int)($a['id'] ?? 0);
            $idB = (int)($b['id'] ?? 0);
            $numA = isset($groupMap[$idA]) ? (string)$groupMap[$idA]['number'] : (string)($a['display_number'] ?? '');
            $numB = isset($groupMap[$idB]) ? (string)$groupMap[$idB]['number'] : (string)($b['display_number'] ?? '');
            $interleafA = array_key_exists($idA, $interleafAnchors);
            $interleafB = array_key_exists($idB, $interleafAnchors);
            if ($interleafA) { $numA = $interleafAnchors[$idA]; }
            if ($interleafB) { $numB = $interleafAnchors[$idB]; }

            $exemptA = trim($numA) === '' && OfferBlockNumberingService::isExempt($a);
            $exemptB = trim($numB) === '' && OfferBlockNumberingService::isExempt($b);
            if ($exemptA !== $exemptB) { return $exemptA ? -1 : 1; }

            $cmp = strcmp(OfferBlockNumberingService::sortKey($numA), OfferBlockNumberingService::sortKey($numB));
            if ($cmp !== 0) { return $cmp; }
            // Ein Zwischenblatt steht vor dem Hauptpunkt, dessen Nummer es als Anker trägt.
            if ($interleafA !== $interleafB) { return $interleafA ? -1 : 1; }

            $parentA = isset($groupMap[$idA]) ? (int)$groupMap[$idA]['parent_id'] : 0;
            $parentB = isset($groupMap[$idB]) ? (int)$groupMap[$idB]['parent_id'] : 0;
            if ($parentA !== $parentB) { return $parentA <=> $parentB; }

            $docA = (int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100);
            $docB = (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100);
            if ($docA !== $docB) { return $docA <=> $docB; }

            $sortA = (int)($a['sort_order'] ?? 100);
            $sortB = (int)($b['sort_order'] ?? 100);
            if ($sortA !== $sortB) { return $sortA <=> $sortB; }
            return $idA <=> $idB;
        });
        return $blocks;
    }

    /**
     * Zwischenblätter (Nutzerauftrag 10.11.2026) tragen keine Nummer. Ihre Position folgt der
     * Angebotsstruktur: Anker ist die sichtbare Nummer des nächsten nummerierten Hauptpunkts,
     * ohne folgenden Hauptpunkt ein Anker hinter allen Nummern (Dokumentende). Der Anker dient nur
     * der Sortierung und wird nie als Nummer angezeigt.
     *
     * @return array<int,string> Instanz-ID => Ankernummer
     */
    public static function interleafAnchors(array $blocks, ?OfferStructureLayout $layout = null): array {
        $hasInterleaf = false;
        foreach ($blocks as $block) {
            if (OfferBlockEditorRegistry::isInterleaf($block)) { $hasInterleaf = true; break; }
        }
        if (!$hasInterleaf) { return []; }
        $units = $layout !== null ? $layout->units($blocks) : OfferStructureService::units($blocks);
        $anchors = [];
        $pending = [];
        foreach ($units as $unit) {
            $parent = (array)($unit['parent'] ?? []);
            $parentId = (int)($parent['id'] ?? 0);
            if ($parentId <= 0) { continue; }
            if (OfferBlockEditorRegistry::isInterleaf($parent)) { $pending[] = $parentId; continue; }
            $number = trim((string)($parent['display_number'] ?? ''));
            if ($number === '' || !$pending) { continue; }
            foreach ($pending as $interleafId) { $anchors[$interleafId] = $number; }
            $pending = [];
        }
        foreach ($pending as $interleafId) { $anchors[$interleafId] = self::INTERLEAF_END_ANCHOR; }
        return $anchors;
    }

    public static function prepareInstances(array $blocks, ?OfferStructureLayout $layout = null): array {
        /*
         * v572: Eine einzige verbindliche Reihenfolge fuer Admin und PDF.
         * Zuerst werden die sichtbaren Nummern aus derselben Parent-Child-Struktur
         * berechnet, danach werden exakt diese Nummern fuer die Sortierung verwendet.
         * Dadurch koennen gespeicherte Altwerte in display_number die PDF-Reihenfolge
         * nicht mehr von der Angebotsansicht abweichen lassen.
         */
        if (!$blocks) { return []; }

        $numbers = OfferBlockNumberingService::visibleNumbers($blocks, $layout);

        foreach ($blocks as &$block) {
            $id = (int)($block['id'] ?? 0);
            if ($id > 0 && array_key_exists($id, $numbers)) {
                $block['display_number'] = (string)$numbers[$id];
            }
        }
        unset($block);

        return self::sortInstances($blocks, $layout);
    }

    public static function childNumberBelongsToParent(array $child, array $parent): bool {
        $parentNumber = trim((string)($parent['display_number'] ?? ''));
        $childNumber = trim((string)($child['display_number'] ?? ''));
        if ($parentNumber === '' || $childNumber === '') { return false; }
        return str_starts_with($childNumber, $parentNumber . '.');
    }

    public static function filterChildrenByParentNumber(array $children, array $parent): array {
        $matched = [];
        foreach ($children as $child) {
            if (self::childNumberBelongsToParent((array)$child, $parent)) {
                $matched[] = $child;
            }
        }
        // Sobald sichtbare Unterpunktnummern vorhanden sind, sind sie verbindlich.
        // Dadurch wird ein Hauptpunkt wie "2 Zusatzleistungen" nicht im PDF als
        // Logistik-Child verschluckt, nur weil sein Typ grundsätzlich road_additional wäre.
        return $matched ?: $children;
    }

    public static function filterSectionsByParentNumber(array $sections, array $parent): array {
        $flat = [];
        foreach ($sections as $rows) {
            foreach ((array)$rows as $row) { $flat[] = $row; }
        }
        $filteredFlat = self::filterChildrenByParentNumber($flat, $parent);
        if ($filteredFlat === $flat) { return $sections; }
        $allowed = [];
        foreach ($filteredFlat as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id > 0) { $allowed[$id] = true; }
        }
        foreach ($sections as $key => $rows) {
            $sections[$key] = array_values(array_filter((array)$rows, static function($row) use ($allowed): bool {
                $id = (int)(is_array($row) ? ($row['id'] ?? 0) : 0);
                return $id > 0 && isset($allowed[$id]);
            }));
        }
        return $sections;
    }

    public static function standardNumberSortKey(array $block): string {
        $number = trim((string)($block['default_display_number'] ?? $block['display_number'] ?? $block['library_default_display_number'] ?? ''));
        if ($number === '0') {
            return '000000000';
        }
        return OfferBlockNumberingService::sortKey($number);
    }
}
