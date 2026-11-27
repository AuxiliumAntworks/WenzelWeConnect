<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Imports the logistics section of one offer into another editable offer.
 * The source offer is read only; every copied block and freight snapshot gets a new ID.
 */
final class OfferLogisticsReuseService
{
    public function preview(PDO $pdo, int $sourceOfferId): array
    {
        // Tenant offer path (Paket C-II-b): source must be an offer of the current tenant with logistics.reuse.
        \App\Tenancy\TenantOfferLogisticsReuse::current()?->source($sourceOfferId);
        $source = $this->sourceOffer($pdo, $sourceOfferId);
        $blocks = $this->logisticsBlocks($pdo, $sourceOfferId);
        $blockIds = array_map(static fn(array $block): int => (int)$block['id'], $blocks);

        return [
            'source' => $source,
            'blocks' => $blocks,
            'block_count' => count($blocks),
            'freight_line_count' => $this->countOfferRows($pdo, 'offer_freight_tariff_lines', $sourceOfferId, $blockIds),
            'matrix_count' => $this->countOfferRows($pdo, 'offer_freight_matrices', $sourceOfferId, $blockIds),
        ];
    }

    public function targets(PDO $pdo, int $sourceOfferId, int $targetCustomerId): array
    {
        if ($targetCustomerId <= 0) {
            return [];
        }
        $tenant = \App\Tenancy\TenantOfferLogisticsReuse::current();
        $tenant?->source($sourceOfferId);
        $source = $this->sourceOffer($pdo, $sourceOfferId);
        if ($targetCustomerId === (int)($source['customer_id'] ?? 0)) {
            return [];
        }
        if ($tenant) {
            try { $tenant->customer($targetCustomerId); } catch (\DomainException) { return []; }
        }

        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offers');
        // Vollständigen Datensatz laden, damit neben dem Status auch eine bereits
        // erfolgte Kundenzustellung durch OfferEditLockService::isLocked erkannt wird.
        $sql = 'SELECT o.* FROM offers o WHERE o.customer_id=:customer_id AND o.id<>:source_id'.($tenant ? ' AND o.tenant_id='.$tenant->tenant() : '');
        if (isset($columns['hidden_at'])) { $sql .= ' AND o.hidden_at IS NULL'; }
        $sql .= ' ORDER BY '.(isset($columns['offer_date']) ? 'o.offer_date DESC,' : '').'o.id DESC LIMIT 100';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':customer_id' => $targetCustomerId, ':source_id' => $sourceOfferId]);

        $targets = [];
        foreach ($stmt->fetchAll() ?: [] as $offer) {
            if (\App\Services\OfferEditLockService::isLocked($offer)) { continue; }
            if ($tenant && !$tenant->targetAllowed($offer)) { continue; }
            $targets[] = [
                'id' => (int)$offer['id'],
                'offer_number' => trim((string)($offer['offer_number'] ?? '')),
                'title' => trim((string)($offer['title'] ?? '')),
                'status' => trim((string)($offer['status'] ?? 'draft')),
                'offer_date' => trim((string)($offer['offer_date'] ?? '')),
            ];
        }
        return $targets;
    }

    public function importInto(PDO $pdo, int $sourceOfferId, int $targetCustomerId, int $targetOfferId, int $userId): int
    {
        if ($targetCustomerId <= 0 || $targetOfferId <= 0) {
            throw new RuntimeException('Bitte wählen Sie Unternehmen und Zielangebot aus.');
        }

        $tenant = \App\Tenancy\TenantOfferLogisticsReuse::current();
        $tenant?->source($sourceOfferId);
        $source = $this->sourceOffer($pdo, $sourceOfferId);
        if ($targetCustomerId === (int)($source['customer_id'] ?? 0)) {
            throw new RuntimeException('Bitte wählen Sie ein anderes Unternehmen als im Ausgangsangebot.');
        }
        $tenant?->target($targetCustomerId, $targetOfferId);
        $targetStmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id AND customer_id=:customer_id LIMIT 1');
        $targetStmt->execute([':id' => $targetOfferId, ':customer_id' => $targetCustomerId]);
        $target = $targetStmt->fetch();
        if (!$target || $targetOfferId === $sourceOfferId) {
            throw new RuntimeException('Das gewählte Zielangebot gehört nicht zum ausgewählten Unternehmen.');
        }
        if (\App\Services\OfferEditLockService::isLocked($target)) {
            throw new RuntimeException('Das Zielangebot ist gesperrt. Bitte wählen Sie einen bearbeitbaren Entwurf oder ein Angebot in Kalkulation.');
        }

        $blocks = $this->logisticsBlocks($pdo, $sourceOfferId);
        if (!$blocks) {
            throw new RuntimeException('Das Ausgangsangebot enthält keine übernehmbaren Logistikbausteine.');
        }

        $tenant?->references($blocks, []);

        // Die Gesellschafts- und Strukturprüfung muss vor der Kopiertransaktion laufen.
        // MySQL führt bei DDL aus älteren Schema-Ensures einen impliziten Commit aus.
        OfferCompanyService::ensureSchema($pdo);
        foreach ($blocks as $block) {
            OfferCompanyService::assertOfferBlocksAllowed($pdo, $targetOfferId, $block);
        }

        $startedTransaction = !$pdo->inTransaction();
        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $blockMap = $this->copyBlocks($pdo, $blocks, $targetOfferId, $userId);
            $snapshotCounts = $this->copyFreightSnapshots($pdo, $sourceOfferId, $targetOfferId, $blocks, $blockMap, $userId, $tenant);
            // Nutzerauftrag 23.11.2026: übernommene Frachtbausteine erhalten eigene Frachtmatrizen (Matrix nur im Angebot).
            FreightMatrixOwnership::detachCopiedOffer($pdo, $targetOfferId, array_values($blockMap), $userId);

            if ($startedTransaction) {
                if (!$pdo->inTransaction()) {
                    throw new RuntimeException('Die Kopiertransaktion wurde unerwartet beendet. Es wurden keine weiteren Daten übernommen.');
                }
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        Audit::log('offer.logistics.imported', $userId, 'offer', (string)$targetOfferId, [
            'source_offer_id' => $sourceOfferId,
            'target_customer_id' => $targetCustomerId,
            'target_offer_id' => $targetOfferId,
            'block_count' => count($blockMap),
            'freight_line_count' => $snapshotCounts['lines'],
            'freight_matrix_count' => $snapshotCounts['matrices'],
        ]);

        return $targetOfferId;
    }

    private function sourceOffer(PDO $pdo, int $sourceOfferId): array
    {
        if ($sourceOfferId <= 0) {
            throw new RuntimeException('Das Ausgangsangebot fehlt.');
        }
        $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
        $stmt->execute([':id' => $sourceOfferId]);
        $source = $stmt->fetch();
        if (!$source) {
            throw new RuntimeException('Das Ausgangsangebot wurde nicht gefunden.');
        }
        return $source;
    }

    private function logisticsBlocks(PDO $pdo, int $sourceOfferId): array
    {
        $stmt = $pdo->prepare('SELECT obi.*, ob.code AS library_code, ob.name AS library_name, ob.block_type, ob.config_json, ob.default_data_json AS library_default_data_json, ob.structure_area_key AS library_structure_area_key
            FROM offer_block_instances obi
            LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
            WHERE obi.offer_id=:offer_id AND COALESCE(obi.is_enabled,1)=1
            ORDER BY COALESCE(obi.document_sort_order,obi.sort_order), obi.sort_order, obi.id');
        $stmt->execute([':offer_id' => $sourceOfferId]);

        $selected = [];
        foreach ($stmt->fetchAll() ?: [] as $block) {
            $area = OfferStructureService::area($block);
            if (OfferServiceGroupPolicy::isGroup($block) || (int)($block['service_group_id']??0)>0 || $area === 'logistics_container' || OfferStructureService::parentAreaForChild($area) === 'logistics_container') {
                $selected[] = $block;
            }
        }
        return $selected;
    }

    private function copyBlocks(PDO $pdo, array $blocks, int $newOfferId, int $userId): array
    {
        $map = [];
        $groupOrder=[];
        if(OfferServiceGroupLayout::hasGroups($blocks)){
            $s=$pdo->prepare('SELECT COALESCE(MAX(service_group_order),0) FROM offer_block_instances WHERE offer_id=? AND service_group_kind IS NOT NULL');$s->execute([$newOfferId]);$last=(int)$s->fetchColumn();
            foreach(OfferServiceGroupLayout::ordered(array_values(array_filter($blocks,[OfferServiceGroupPolicy::class,'isGroup']))) as $g)$groupOrder[(int)$g['id']]=($last+=10);
        }
        foreach ($blocks as $sourceBlock) {
            $oldId = (int)$sourceBlock['id'];
            $row = $sourceBlock;
            if(isset($groupOrder[$oldId]))$row['service_group_order']=$groupOrder[$oldId];
            unset($row['id'], $row['structure_parent_id']);
            $row['offer_id'] = $newOfferId;
            $row['created_by'] = $userId;
            $row['updated_by'] = $userId;
            $row['created_at'] = date('Y-m-d H:i:s');
            $row['updated_at'] = date('Y-m-d H:i:s');
            $newId = $this->insertRow($pdo, 'offer_block_instances', $row, true);
            $map[$oldId] = $newId;
        }

        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_instances');
        $updateParent = isset($columns['structure_parent_id'])
            ? $pdo->prepare('UPDATE offer_block_instances SET structure_parent_id=:parent_id WHERE id=:id AND offer_id=:offer_id')
            : null;
        $updateData = isset($columns['data_json'])
            ? $pdo->prepare('UPDATE offer_block_instances SET data_json=:data_json WHERE id=:id AND offer_id=:offer_id')
            : null;

        foreach ($blocks as $sourceBlock) {
            $oldId = (int)$sourceBlock['id'];
            $newId = (int)$map[$oldId];
            $oldParentId = (int)($sourceBlock['structure_parent_id'] ?? 0);
            if ($updateParent && $oldParentId > 0 && isset($map[$oldParentId])) {
                $updateParent->execute([':parent_id' => $map[$oldParentId], ':id' => $newId, ':offer_id' => $newOfferId]);
            }
            if ($updateData && trim((string)($sourceBlock['data_json'] ?? '')) !== '') {
                $rewritten = self::rewriteBlockData((string)$sourceBlock['data_json'], $map);
                $updateData->execute([':data_json' => $rewritten, ':id' => $newId, ':offer_id' => $newOfferId]);
            }
        }
        OfferServiceGroupService::remapClonedGroups($pdo,$newOfferId,$map);
        return $map;
    }

    public static function rewriteBlockData(string $json, array $blockMap): string
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return $json;
        }
        $rewrite = static function (array &$node) use (&$rewrite, $blockMap): void {
            foreach ($node as $key => &$value) {
                if ($key === 'logistics_child_ids' && is_array($value)) {
                    $value = array_values(array_filter(array_map(
                        static fn($id): ?int => isset($blockMap[(int)$id]) ? (int)$blockMap[(int)$id] : null,
                        $value
                    ), static fn(?int $id): bool => $id !== null));
                    continue;
                }
                if (is_array($value)) {
                    $rewrite($value);
                }
            }
            unset($value);
        };
        $rewrite($data);
        return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function copyFreightSnapshots(PDO $pdo, int $sourceOfferId, int $newOfferId, array $blocks, array $blockMap, int $userId, ?\App\Tenancy\TenantOfferLogisticsReuse $tenant = null): array
    {
        $sourceBlockIds = array_keys($blockMap);
        $freightBlockIds = [];
        foreach ($blocks as $block) {
            if (OfferStructureService::area($block) === 'road_freight') {
                $freightBlockIds[] = (int)$block['id'];
            }
        }
        $legacyTargetBlockId = count($freightBlockIds) === 1 ? (int)($blockMap[$freightBlockIds[0]] ?? 0) : 0;
        $lineMap = [];
        $matrixMap = [];
        $rowMap = [];

        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_tariff_lines')) {
            foreach ($this->offerRows($pdo, 'offer_freight_tariff_lines', $sourceOfferId, $sourceBlockIds, $legacyTargetBlockId > 0) as $row) {
                $tenant?->references([], [$row]);
                $oldId = (int)$row['id'];
                $oldBlockId = (int)($row['block_instance_id'] ?? 0);
                $row['offer_id'] = $newOfferId;
                $row['block_instance_id'] = $oldBlockId > 0 ? ($blockMap[$oldBlockId] ?? null) : ($legacyTargetBlockId ?: null);
                $row['created_by'] = $userId;
                $row['updated_by'] = $userId;
                $row['created_at'] = date('Y-m-d H:i:s');
                $row['updated_at'] = date('Y-m-d H:i:s');
                $lineMap[$oldId] = $this->insertRow($pdo, 'offer_freight_tariff_lines', $row, true);
            }
        }

        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) {
            foreach ($this->offerRows($pdo, 'offer_freight_matrices', $sourceOfferId, $sourceBlockIds, $legacyTargetBlockId > 0) as $row) {
                $tenant?->references([], [$row]);
                $oldId = (int)$row['id'];
                $oldBlockId = (int)($row['block_instance_id'] ?? 0);
                $row['offer_id'] = $newOfferId;
                $row['block_instance_id'] = $oldBlockId > 0 ? ($blockMap[$oldBlockId] ?? null) : ($legacyTargetBlockId ?: null);
                $row['created_by'] = $userId;
                $row['updated_by'] = $userId;
                $row['created_at'] = date('Y-m-d H:i:s');
                $row['updated_at'] = date('Y-m-d H:i:s');
                $matrixMap[$oldId] = $this->insertRow($pdo, 'offer_freight_matrices', $row, true);
            }
        }

        if ($matrixMap && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_rows')) {
            $rows = $this->rowsByIds($pdo, 'offer_freight_matrix_rows', 'offer_matrix_id', array_keys($matrixMap));
            foreach ($rows as $row) {
                $oldId = (int)$row['id'];
                $row['offer_matrix_id'] = $matrixMap[(int)$row['offer_matrix_id']];
                $row['created_at'] = date('Y-m-d H:i:s');
                $row['updated_at'] = date('Y-m-d H:i:s');
                $rowMap[$oldId] = $this->insertRow($pdo, 'offer_freight_matrix_rows', $row, true);
            }
        }

        if ($matrixMap && $rowMap && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_cells')) {
            foreach ($this->rowsByIds($pdo, 'offer_freight_matrix_cells', 'offer_matrix_id', array_keys($matrixMap)) as $row) {
                $row['offer_matrix_id'] = $matrixMap[(int)$row['offer_matrix_id']];
                $row['offer_matrix_row_id'] = $rowMap[(int)$row['offer_matrix_row_id']];
                $oldLineId = (int)($row['source_offer_line_id'] ?? 0);
                $row['source_offer_line_id'] = $oldLineId > 0 ? ($lineMap[$oldLineId] ?? null) : null;
                $row['created_at'] = date('Y-m-d H:i:s');
                $row['updated_at'] = date('Y-m-d H:i:s');
                $this->insertRow($pdo, 'offer_freight_matrix_cells', $row);
            }
        }

        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_price_adjustments')) {
            foreach ($this->offerRows($pdo, 'offer_freight_price_adjustments', $sourceOfferId, $sourceBlockIds, $legacyTargetBlockId > 0) as $row) {
                $tenant?->references([], [$row]);
                $oldBlockId = (int)($row['block_instance_id'] ?? 0);
                $oldMatrixId = (int)($row['offer_matrix_id'] ?? 0);
                $row['offer_id'] = $newOfferId;
                $row['block_instance_id'] = $oldBlockId > 0 ? ($blockMap[$oldBlockId] ?? null) : ($legacyTargetBlockId ?: null);
                $row['offer_matrix_id'] = $oldMatrixId > 0 ? ($matrixMap[$oldMatrixId] ?? null) : null;
                $row['created_by'] = $userId;
                $row['created_at'] = date('Y-m-d H:i:s');
                $this->insertRow($pdo, 'offer_freight_price_adjustments', $row);
            }
        }

        return ['lines' => count($lineMap), 'matrices' => count($matrixMap)];
    }

    private function offerRows(PDO $pdo, string $table, int $offerId, array $blockIds, bool $includeNullBlock): array
    {
        if (!$blockIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($blockIds), '?'));
        $sql = 'SELECT * FROM `'.$table.'` WHERE offer_id=? AND (block_instance_id IN ('.$placeholders.')'.($includeNullBlock ? ' OR block_instance_id IS NULL OR block_instance_id=0' : '').') ORDER BY id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge([$offerId], array_values($blockIds)));
        return $stmt->fetchAll() ?: [];
    }

    private function rowsByIds(PDO $pdo, string $table, string $column, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare('SELECT * FROM `'.$table.'` WHERE `'.$column.'` IN ('.$placeholders.') ORDER BY id');
        $stmt->execute(array_values($ids));
        return $stmt->fetchAll() ?: [];
    }

    private function countOfferRows(PDO $pdo, string $table, int $offerId, array $blockIds): int
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $table) || !$blockIds) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($blockIds), '?'));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE offer_id=? AND (block_instance_id IN ('.$placeholders.') OR block_instance_id IS NULL OR block_instance_id=0)');
        $stmt->execute(array_merge([$offerId], array_values($blockIds)));
        return (int)$stmt->fetchColumn();
    }

    private function insertRow(PDO $pdo, string $table, array $row, bool $returnId = false): int
    {
        unset($row['id']);
        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, $table);
        $row = array_intersect_key($row, $columns);
        if (!$row) {
            throw new RuntimeException('Für '.$table.' konnten keine kompatiblen Daten übernommen werden.');
        }
        $names = array_keys($row);
        $quoted = array_map(static fn(string $name): string => '`'.$name.'`', $names);
        $placeholders = array_map(static fn(string $name): string => ':'.$name, $names);
        $params = [];
        foreach ($row as $name => $value) {
            $params[':'.$name] = $value;
        }
        $pdo->prepare('INSERT INTO `'.$table.'` ('.implode(',', $quoted).') VALUES ('.implode(',', $placeholders).')')->execute($params);
        if (!$returnId) {
            return 0;
        }
        $id = method_exists($pdo, 'lastInsertIdForTable') ? (int)$pdo->lastInsertIdForTable($table) : (int)$pdo->lastInsertId();
        if ($id <= 0) {
            throw new RuntimeException('Die neue ID in '.$table.' konnte nicht ermittelt werden.');
        }
        return $id;
    }
}
