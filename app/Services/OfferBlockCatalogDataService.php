<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class OfferBlockCatalogDataService
{
    /** @return array<string, mixed> */
    public function load(PDO $pdo): array
    {
        \App\Services\OfferBlockCategoryService::syncDerivedTypes($pdo);
        $cats=[]; // v281: Bausteinkategorien entfernt; Kategorien sind für die fachliche Gruppierung führend.
        $groups=$pdo->query('SELECT * FROM offer_block_groups WHERE is_active=1 ORDER BY sort_order,name')->fetchAll();
        $sectors=\App\Services\OfferBlockSectorService::options($pdo);
        $hasSectorColumn=OfferBlockSectorSchemaService::hasLegacyColumn($pdo);
        $hasSectorTable=OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sectors');
        $hasSectorJoin = $hasSectorColumn && $hasSectorTable;

        $filterQ = trim((string)($_GET['q'] ?? ''));
        $filterCategory = 0;
        $filterGroup = trim((string)($_GET['group_code'] ?? ''));
        $filterSector = trim((string)($_GET['sector_code'] ?? ''));
        $filterType = ''; // Fachtyp wird automatisch abgeleitet und nicht manuell gefiltert.
        $filterStatus = trim((string)($_GET['status'] ?? ''));
        $filterStandard = trim((string)($_GET['standard'] ?? ''));

        $where = [];
        $params = [];
        if ($filterQ !== '') {
            // PDO/MariaDB kann bei deaktivierter Emulation denselben benannten Platzhalter
            // nicht zuverlässig mehrfach in einer Abfrage verwenden. Deshalb bekommt jedes
            // LIKE-Feld einen eigenen Parameter. Das verhindert HY093 / Error 500 bei q=...
            $like = '%' . $filterQ . '%';
            $qParts = [];
            $qFields = [
                'b.name',
                'b.code',
                'b.description',
                'b.default_title',
                'b.default_content',
                'b.default_data_json',
                'c.name',
                'c.description',
                'g.name',
                'g.code',
                'g.description',
            ];
            if ($hasSectorJoin) {
                $qFields[] = 's.name';
                $qFields[] = 's.code';
                $qFields[] = 's.description';
            }
            foreach ($qFields as $idx => $field) {
                $ph = ':q' . $idx;
                $qParts[] = $field . ' LIKE ' . $ph;
                $params[$ph] = $like;
            }
            $where[] = '(' . implode(' OR ', $qParts) . ')';
        }
        if ($filterGroup !== '') {
            $where[] = 'b.group_code = :group_code';
            $params[':group_code'] = $filterGroup;
        }
        if ($filterSector !== '') {
            if (OfferBlockSectorSchemaService::tableExists($pdo, 'offer_block_sector_map')) {
                $where[] = '(EXISTS (SELECT 1 FROM offer_block_sector_map bsm WHERE bsm.block_id=b.id AND bsm.sector_code=:sector_code)'.($hasSectorColumn ? ' OR b.sector_code=:sector_code_old' : '').')';
                $params[':sector_code'] = $filterSector;
                if ($hasSectorColumn) { $params[':sector_code_old'] = $filterSector; }
            } elseif ($hasSectorColumn) {
                $where[] = 'b.sector_code = :sector_code';
                $params[':sector_code'] = $filterSector;
            }
        }
        $hasDeletedColumnForBlocks = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at');
        if ($filterStatus === 'deleted' && $hasDeletedColumnForBlocks) {
            $where[] = 'b.deleted_at IS NOT NULL';
        } else {
            if ($hasDeletedColumnForBlocks) { $where[] = 'b.deleted_at IS NULL'; }
            if ($filterStatus === 'active') {
                $where[] = 'b.is_active = 1';
            } elseif ($filterStatus === 'inactive') {
                $where[] = 'b.is_active = 0';
            } elseif ($filterStatus === 'required') {
                $where[] = 'b.is_required = 1';
            } elseif ($filterStatus === 'repeatable') {
                $where[] = 'b.is_repeatable = 1';
            }
        }
        if ($filterStandard === 'with') {
            $where[] = "(COALESCE(b.default_title,'') <> '' OR COALESCE(b.default_content,'') <> '' OR COALESCE(b.default_data_json,'') <> '')";
        } elseif ($filterStandard === 'without') {
            $where[] = "(COALESCE(b.default_title,'') = '' AND COALESCE(b.default_content,'') = '' AND COALESCE(b.default_data_json,'') = '')";
        }

        $sectorSqlSelect = $hasSectorColumn ? ', b.sector_code' : ', \'general\' AS sector_code';
        $sectorSqlSelect .= $hasSectorJoin ? ', s.name AS sector_name' : ', \'Allgemein\' AS sector_name';
        $sectorSqlJoin = ($hasSectorColumn && $hasSectorTable) ? ' LEFT JOIN offer_block_sectors s ON s.code=b.sector_code' : '';
        $sql = 'SELECT b.*, c.name AS category_name, g.name AS group_name'.$sectorSqlSelect.' FROM offer_blocks b JOIN offer_block_categories c ON c.id=b.category_id LEFT JOIN offer_block_groups g ON g.code=b.group_code'.$sectorSqlJoin;
        if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
        // Keine nicht vorhandene SQL-Funktion im ORDER BY verwenden. Die fachliche Sortierung
        // nach Hauptnummer/Nummerierung erfolgt anschließend stabil in PHP.
        $sql .= ' ORDER BY '.($hasSectorJoin ? 'COALESCE(s.sort_order,10),' : '').' COALESCE(g.sort_order,999999), b.default_display_number, b.sort_order, c.sort_order, b.name';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $catalogStructureRules = OfferBlockOrderingService::templateStructureRules();
        $blocks = OfferBlockOrderingService::sortTemplates($stmt->fetchAll(), $catalogStructureRules);
        $structureNumbers = [];
        foreach ($catalogStructureRules as $rule) {
            $structureNumbers[(string)$rule['area_key']] = (string)$rule['sort_order'];
        }
        $blockStructureNumbers = [];
        foreach ($blocks as $block) {
            $blockStructureNumbers[(int)$block['id']] = $structureNumbers[OfferStructureService::area($block)] ?? '—';
        }

        $allBlocksWhere = (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'deleted_at') && $filterStatus !== 'deleted') ? ' WHERE b.deleted_at IS NULL' : '';
        $allBlocks=$pdo->query('SELECT b.*, c.name AS category_name'.$sectorSqlSelect.' FROM offer_blocks b JOIN offer_block_categories c ON c.id=b.category_id'.$sectorSqlJoin.$allBlocksWhere.' ORDER BY b.default_display_number,b.sort_order,c.sort_order,b.name')->fetchAll();
        $allBlocks=OfferBlockOrderingService::sortTemplates($allBlocks, $catalogStructureRules);
        $totalBlocks = count($allBlocks);
        $activeBlocks = 0; $requiredBlocks = 0; $repeatableBlocks = 0; $standardBlocks = 0;
        foreach ($allBlocks as $metricBlock) {
            if (!empty($metricBlock['is_active'])) { $activeBlocks++; }
            if (!empty($metricBlock['is_required'])) { $requiredBlocks++; }
            if (!empty($metricBlock['is_repeatable'])) { $repeatableBlocks++; }
            if (trim((string)($metricBlock['default_title'] ?? '')) !== '' || trim((string)($metricBlock['default_content'] ?? '')) !== '' || trim((string)($metricBlock['default_data_json'] ?? '')) !== '') { $standardBlocks++; }
        }

        $editId=(int)($_GET['edit'] ?? 0);
        $editBlock=null;
        foreach($allBlocks as $candidate) { if ((int)$candidate['id'] === $editId) { $editBlock = $candidate; break; } }
        if (!$editBlock && $editId > 0) {
            $stmtEdit = $pdo->prepare('SELECT b.*, c.name AS category_name'.$sectorSqlSelect.' FROM offer_blocks b JOIN offer_block_categories c ON c.id=b.category_id'.$sectorSqlJoin.' WHERE b.id=:id LIMIT 1');
            $stmtEdit->execute([':id'=>$editId]);
            $editBlock = $stmtEdit->fetch() ?: null;
        }

        $blockTypeLabels = [];
        foreach ($blocks as $typeBlock) {
            $blockTypeLabels[(int)$typeBlock['id']] = OfferBlockCategoryService::typeLabel((string)$typeBlock['block_type']);
        }
        $derivedFachtyp = '';
        $derivedFachtypLabel = '';
        $requiredGroupForEdit = '';
        $requiredGroupName = '';
        if ($editBlock) {
            // The edit form has always used the detected editor, while sync
            // derives the stored type from the raw configured editor value.
            $editorKindForCategory = OfferBlockEditorRegistry::kind($editBlock);
            $derivedFachtyp = OfferBlockCategoryService::deriveType((string)$editBlock['group_code'], $editorKindForCategory, (string)$editBlock['code']);
            $derivedFachtypLabel = OfferBlockCategoryService::typeLabel($derivedFachtyp);
            $requiredGroupForEdit = OfferBlockCategoryService::requiredGroupCode($editorKindForCategory, (string)$editBlock['code']);
            $requiredGroupName = $requiredGroupForEdit;
            if ($requiredGroupForEdit !== '') {
                foreach ($groups as $group) {
                    if ((string)$group['code'] === $requiredGroupForEdit) {
                        $requiredGroupName = (string)$group['name'];
                        break;
                    }
                }
            }
        }

        $blockSectors = OfferBlockSectorService::forBlocks($pdo, $blocks);
        $editSectorCodes = $editBlock ? OfferBlockSectorService::codes($pdo, (int)$editBlock['id'], (string)($editBlock['sector_code'] ?? 'general')) : [];

        $cooperationIntroTemplateForEdit = '';
        if ($editBlock && OfferPdfDocumentService::isIntroBlock($editBlock)) {
            $cooperationDefaults = OfferBlockDataService::defaultData($editBlock);
            $cooperationIntroTemplateForEdit = trim((string)($cooperationDefaults['cooperation_intro_template'] ?? ''));
            if ($cooperationIntroTemplateForEdit === '') {
                $cooperationIntroTemplateForEdit = OfferSettingStore::get($pdo, 'cooperation_intro_template', CooperationTemplateService::defaultTemplate());
            }
        }

        $countryOptions = CountryCatalogService::options($pdo);
        return get_defined_vars();
    }
}
