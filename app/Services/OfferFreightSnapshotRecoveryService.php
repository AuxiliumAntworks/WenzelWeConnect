<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Audits and repairs historical offer-owned freight snapshots from saved offer data only.
 * Live tariff tables are deliberately never read.
 */
final class OfferFreightSnapshotRecoveryService
{
    private int $virtualId = -1;

    public function __construct(private readonly PDO $pdo) {}

    public function run(bool $apply = false, ?int $offerId = null): array
    {
        if ($offerId !== null && $offerId < 1) {
            throw new \InvalidArgumentException('Ungültige Angebots-ID.');
        }
        if ($this->pdo->inTransaction()) {
            throw new \LogicException('Die Frachtstand-Reparatur verwaltet ihre Transaktion selbst.');
        }
        $this->assertRequiredSchema();

        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ'.($apply ? '' : ', READ ONLY'));
        $this->pdo->beginTransaction();
        try {
            $lock = $apply ? ' FOR UPDATE' : '';
            $offers = $this->load('SELECT o.id,o.tenant_id FROM offers o', 'o.id', $offerId, $lock);
            if ($offerId !== null && !$offers) {
                throw new DomainException('Angebot nicht gefunden.');
            }
            $blocks = $this->load(
                'SELECT b.*,ob.config_json FROM offer_block_instances b '
                .'LEFT JOIN offer_blocks ob ON ob.id=b.block_id '
                .'JOIN offers o ON o.id=b.offer_id',
                'o.id',
                $offerId,
                $lock
            );
            $matrices = $this->load('SELECT m.* FROM offer_freight_matrices m JOIN offers o ON o.id=m.offer_id', 'o.id', $offerId, $lock);
            $rows = $this->load('SELECT r.* FROM offer_freight_matrix_rows r JOIN offer_freight_matrices m ON m.id=r.offer_matrix_id JOIN offers o ON o.id=m.offer_id', 'o.id', $offerId, $lock);
            $cells = $this->load('SELECT c.* FROM offer_freight_matrix_cells c JOIN offer_freight_matrices m ON m.id=c.offer_matrix_id JOIN offers o ON o.id=m.offer_id', 'o.id', $offerId, $lock);
            $lines = $this->load('SELECT l.* FROM offer_freight_tariff_lines l JOIN offers o ON o.id=l.offer_id', 'o.id', $offerId, $lock);
            $orphanCells = $this->loadOrphanLinkedCells($offerId, $lock);

            $report = [
                'mode'=>$apply ? 'apply' : 'check',
                'offer_filter'=>$offerId,
                'offers_scanned'=>count($offers),
                'active_freight_blocks'=>0,
                'lines_scanned'=>count($lines),
                'lines_complete'=>0,
                'lines_with_stale_source_row_reference'=>0,
                'lines_repairable'=>0,
                'repairable_offers'=>0,
                'lines_repaired'=>0,
                'lines_inactive'=>0,
                'lines_review_required'=>0,
                'matrix_tenant_assignments_pending'=>0,
                'matrix_tenant_assignments_applied'=>0,
                'rows_created'=>0,
                'cells_linked'=>0,
                'cell_rows_relinked'=>0,
                'orphan_cells_adopted'=>0,
                'cells_created'=>0,
                'issue_counts'=>[],
                'issues'=>[],
                'repair_candidates'=>[],
                'repair_groups'=>[],
                'affected_offers'=>0,
                'review_groups'=>[],
            ];

            $offerMap = $this->groupById($offers);
            $blockMap = $this->groupByOfferAndId($blocks);
            $matrixMap = $this->groupByOfferAndId($matrices);
            $lineMap = $this->groupByOffer($lines);
            $rowsByMatrix = $this->groupBy($rows, 'offer_matrix_id');
            $cellsByMatrix = $this->groupBy($cells, 'offer_matrix_id');
            $orphanCellsByLine = $this->groupBy($orphanCells, 'source_offer_line_id');
            $orphanMatrixSources = [];
            foreach ($orphanCells as $orphanCell) {
                $orphanOffer = (int)($orphanCell['line_offer_id'] ?? 0);
                $orphanBlock = (int)($orphanCell['line_block_instance_id'] ?? 0);
                $orphanMatrix = (int)($orphanCell['offer_matrix_id'] ?? 0);
                if ($orphanOffer > 0 && $orphanBlock > 0 && $orphanMatrix > 0) {
                    $orphanMatrixSources[$orphanOffer][$orphanBlock][$orphanMatrix] = true;
                }
            }
            $invalidMatrices = [];

            $assignTenant = $apply ? $this->pdo->prepare(
                'UPDATE offer_freight_matrices SET tenant_id=:tenant_id,updated_at=COALESCE(updated_at,NOW()) '
                .'WHERE id=:id AND offer_id=:offer_id AND tenant_id IS NULL'
            ) : null;
            foreach ($matrixMap as $offer => &$offerMatrices) {
                $tenant = (int)($offerMap[$offer]['tenant_id'] ?? 0);
                foreach ($offerMatrices as $id => &$matrix) {
                    $assigned = (int)($matrix['tenant_id'] ?? 0);
                    if ($tenant < 1) {
                        $invalidMatrices[$id] = true;
                        $this->issue($report, 'offer_without_tenant', 'offer', $offer);
                        continue;
                    }
                    if ($assigned > 0 && $assigned !== $tenant) {
                        $invalidMatrices[$id] = true;
                        $this->issue($report, 'foreign_matrix_tenant', 'matrix', $offer, (int)($matrix['block_instance_id'] ?? 0), 0, $id);
                        continue;
                    }
                    if ($assigned === 0) {
                        $report['matrix_tenant_assignments_pending']++;
                        if ($apply) {
                            if (!$assignTenant) { throw new \LogicException('Schreibabfrage fehlt.'); }
                            $assignTenant->execute([':tenant_id'=>$tenant, ':id'=>$id, ':offer_id'=>$offer]);
                            if ($assignTenant->rowCount() !== 1) {
                                throw new RuntimeException('Mandantenzuordnung der Angebotsmatrix wurde parallel geändert.');
                            }
                            $report['matrix_tenant_assignments_applied']++;
                        }
                        $matrix['tenant_id'] = $tenant;
                    }
                }
                unset($matrix);
            }
            unset($offerMatrices);

            foreach ($offerMap as $offer => $offerRow) {
                $offerBlocks = array_values($blockMap[$offer] ?? []);
                usort($offerBlocks, static fn(array $a, array $b): int =>
                    ((int)($a['document_sort_order'] ?? $a['sort_order'] ?? 100) <=> (int)($b['document_sort_order'] ?? $b['sort_order'] ?? 100))
                    ?: ((int)$a['id'] <=> (int)$b['id'])
                );
                $selection = $this->selectMatrices(
                    $report,
                    $offer,
                    $offerBlocks,
                    array_values($matrixMap[$offer] ?? []),
                    $invalidMatrices
                );
                $recoveredLegacyLines = [];
                foreach ($selection as $blockId => $matrix) {
                    if (!is_array($matrix) || !empty($rowsByMatrix[(int)$matrix['id']])
                        || !empty($cellsByMatrix[(int)$matrix['id']])) {
                        continue;
                    }
                    $blockLines = array_values(array_filter($lineMap[$offer] ?? [], static fn(array $line): bool =>
                        (int)($line['block_instance_id'] ?? 0) === (int)$blockId
                    ));
                    $plan = OfferFreightLegacyRowRecovery::plan($matrix, $blockLines, $orphanCellsByLine);
                    if ($plan) {
                        $recoveredLegacyLines += $this->recoverLegacyRows($report, $matrix, $plan, $apply);
                    }
                }
                foreach ($lineMap[$offer] ?? [] as $line) {
                    if (isset($recoveredLegacyLines[(int)$line['id']])) { continue; }
                    $this->reconcileLine(
                        $report,
                        $line,
                        $blockMap[$offer] ?? [],
                        $selection,
                        $rowsByMatrix,
                        $cellsByMatrix,
                        $orphanCellsByLine,
                        $orphanMatrixSources[$offer] ?? [],
                        $apply
                    );
                }
            }

            ksort($report['issue_counts']);
            $report['repair_groups'] = $this->buildRepairGroups($report['repair_candidates']);
            $report['repairable_offers'] = count($report['repair_groups']);
            $report['review_groups'] = $this->buildReviewGroups($report['issues']);
            $report['affected_offers'] = count($report['review_groups']);
            if ($apply) {
                $this->pdo->commit();
            } else {
                $this->pdo->rollBack();
            }
            return $report;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    private function assertRequiredSchema(): void
    {
        $required = [
            'offers'=>['id','tenant_id'],
            'offer_blocks'=>['id','config_json'],
            'offer_block_instances'=>['id','offer_id','block_id'],
            'offer_freight_matrices'=>['id','tenant_id','offer_id'],
            'offer_freight_matrix_rows'=>['id','offer_matrix_id'],
            'offer_freight_matrix_cells'=>['id','offer_matrix_id','offer_matrix_row_id'],
            'offer_freight_tariff_lines'=>['id','offer_id'],
        ];
        foreach ($required as $table => $columns) {
            if (!DatabaseSchema::tableExists($this->pdo, $table)) {
                throw new RuntimeException('Datenbankschema unvollständig: Tabelle '.$table.' fehlt. Es wurden keine Daten geändert.');
            }
            foreach ($columns as $column) {
                if (!DatabaseSchema::hasColumn($this->pdo, $table, $column)) {
                    $migration = $table === 'offers' && $column === 'tenant_id'
                        ? ' Zuerst Migration 355_offer_tenant_ownership.sql einspielen.'
                        : '';
                    throw new RuntimeException('Datenbankschema unvollständig: '.$table.'.'.$column.' fehlt.'.$migration.' Es wurden keine Daten geändert.');
                }
            }
        }
    }

    private function load(string $sql, string $filterColumn, ?int $offerId, string $lock): array
    {
        $params = [];
        if ($offerId !== null) {
            $sql .= ' WHERE '.$filterColumn.'=:offer_id';
            $params[':offer_id'] = $offerId;
        }
        $sql .= ' ORDER BY '.$filterColumn.',1'.$lock;
        $query = $this->pdo->prepare($sql);
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function loadOrphanLinkedCells(?int $offerId, string $lock): array
    {
        $sql = 'SELECT c.*,l.offer_id AS line_offer_id,l.block_instance_id AS line_block_instance_id '
            .'FROM offer_freight_matrix_cells c '
            .'JOIN offer_freight_tariff_lines l ON l.id=c.source_offer_line_id '
            .'JOIN offers o ON o.id=l.offer_id '
            .'LEFT JOIN offer_freight_matrices parent ON parent.id=c.offer_matrix_id '
            .'WHERE parent.id IS NULL';
        $params = [];
        if ($offerId !== null) {
            $sql .= ' AND o.id=:offer_id';
            $params[':offer_id'] = $offerId;
        }
        $sql .= ' ORDER BY o.id,c.id'.$lock;
        $query = $this->pdo->prepare($sql);
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private function selectMatrices(array &$report, int $offer, array $blocks, array $matrices, array $invalidMatrices): array
    {
        usort($matrices, [self::class, 'newestMatrixFirst']);
        $selection = [];
        $used = [];
        foreach ($blocks as $block) {
            $blockId = (int)($block['id'] ?? 0);
            if ($blockId < 1 || (int)($block['is_enabled'] ?? 1) !== 1 || !OfferBlockEditorRegistry::isFreightMatrix($block)) {
                continue;
            }
            $report['active_freight_blocks']++;
            $candidate = null;
            foreach ($matrices as $matrix) {
                $matrixId = (int)$matrix['id'];
                if (!isset($invalidMatrices[$matrixId]) && (int)($matrix['block_instance_id'] ?? 0) === $blockId) {
                    $candidate = $matrix;
                    break;
                }
            }
            if ($candidate === null) {
                try {
                    $tariff = $this->blockTariff($block);
                } catch (DomainException) {
                    $this->issue($report, 'invalid_block_tariff_reference', 'block', $offer, $blockId);
                    $selection[$blockId] = null;
                    continue;
                }
                if ($tariff > 0) {
                    foreach ($matrices as $matrix) {
                        $matrixId = (int)$matrix['id'];
                        if (!isset($invalidMatrices[$matrixId])
                            && (int)($matrix['block_instance_id'] ?? 0) === 0
                            && (int)($matrix['source_tariff_set_id'] ?? 0) === $tariff) {
                            $candidate = $matrix;
                            break;
                        }
                    }
                }
            }
            if ($candidate === null) {
                $this->issue($report, 'missing_matrix_snapshot', 'block', $offer, $blockId);
                $selection[$blockId] = null;
                continue;
            }
            $matrixId = (int)$candidate['id'];
            if (isset($used[$matrixId])) {
                $this->issue($report, 'shared_unassigned_matrix', 'block', $offer, $blockId, 0, $matrixId);
                $selection[$blockId] = null;
                continue;
            }
            $used[$matrixId] = true;
            $selection[$blockId] = $candidate;
        }
        return $selection;
    }

    private function reconcileLine(
        array &$report,
        array $line,
        array $blocks,
        array $selection,
        array &$rowsByMatrix,
        array &$cellsByMatrix,
        array $orphanCellsByLine,
        array $orphanMatrixSourcesByBlock,
        bool $apply
    ): void {
        $offer = (int)($line['offer_id'] ?? 0);
        $lineId = (int)($line['id'] ?? 0);
        $blockId = (int)($line['block_instance_id'] ?? 0);
        if ($offer < 1 || $lineId < 1) {
            throw new DomainException('Ungültige gespeicherte Frachtposition.');
        }
        if ($blockId < 1) {
            $this->reviewLine($report, 'missing_block_assignment', $offer, 0, $lineId);
            return;
        }
        $block = $blocks[$blockId] ?? null;
        if (!is_array($block)) {
            $this->reviewLine($report, 'missing_offer_block', $offer, $blockId, $lineId);
            return;
        }
        if ((int)($block['is_enabled'] ?? 1) !== 1) {
            $report['lines_inactive']++;
            return;
        }
        if (!OfferBlockEditorRegistry::isFreightMatrix($block)) {
            $this->reviewLine($report, 'line_on_non_matrix_block', $offer, $blockId, $lineId);
            return;
        }
        $matrix = $selection[$blockId] ?? null;
        if (!is_array($matrix)) {
            $this->reviewLine($report, 'missing_matrix_snapshot', $offer, $blockId, $lineId);
            return;
        }
        $matrixId = (int)$matrix['id'];
        $lineTariff = (int)($line['tariff_set_id'] ?? 0);
        $matrixTariff = (int)($matrix['source_tariff_set_id'] ?? 0);
        if ($lineTariff > 0 && $matrixTariff > 0 && $lineTariff !== $matrixTariff) {
            $this->reviewLine($report, 'tariff_snapshot_mismatch', $offer, $blockId, $lineId, $matrixId);
            return;
        }

        $matrixRows = $rowsByMatrix[$matrixId] ?? [];
        $priceRowId = (int)($line['price_row_id'] ?? 0);
        $matchingRows = [];
        if ($priceRowId > 0) {
            $matchingRows = array_values(array_filter($matrixRows, static fn(array $row): bool => (int)($row['source_price_row_id'] ?? 0) === $priceRowId));
        } else {
            $label = trim((string)($line['from_text'] ?? ''));
            $pallets = (int)($line['pallet_count'] ?? 0);
            if ($label !== '') {
                $matchingRows = array_values(array_filter($matrixRows, static fn(array $row): bool =>
                    trim((string)($row['row_label'] ?? '')) === $label
                    && (int)($row['pallet_count'] ?? 0) === $pallets
                ));
            }
            if (!$matchingRows && ($legacyLabel = OfferFreightLegacyRowRecovery::rowLabel($line)) !== null) {
                $matchingRows = array_values(array_filter($matrixRows, static fn(array $row): bool =>
                    (int)($row['source_price_row_id'] ?? 0) === 0
                    && trim((string)($row['row_label'] ?? '')) === $legacyLabel
                    && (int)($row['pallet_count'] ?? 0) === $pallets
                ));
            }
        }
        if (count($matchingRows) > 1) {
            $this->reviewLine($report, 'ambiguous_matrix_row', $offer, $blockId, $lineId, $matrixId);
            return;
        }

        $zoneId = (int)($line['zone_id'] ?? 0);
        if ($zoneId < 1) {
            $this->reviewLine($report, 'missing_saved_zone_reference', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        $matrixCells = $cellsByMatrix[$matrixId] ?? [];
        $linked = array_values(array_filter($matrixCells, static fn(array $cell): bool => (int)($cell['source_offer_line_id'] ?? 0) === $lineId));
        if (count($linked) > 1) {
            $this->reviewLine($report, 'duplicate_line_link', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        $zoneCells = array_values(array_filter($matrixCells, static fn(array $cell): bool => (int)($cell['source_zone_id'] ?? 0) === $zoneId));
        $zoneMeta = [];
        foreach ($zoneCells as $cell) {
            $zoneNo = (int)($cell['zone_no'] ?? 0);
            $currency = strtoupper(trim((string)($cell['currency'] ?? $matrix['currency'] ?? '')));
            if ($zoneNo > 0 && preg_match('/^[A-Z]{3}$/D', $currency)) {
                $key = $zoneNo.'|'.trim((string)($cell['zone_label'] ?? '')).'|'.$currency;
                $zoneMeta[$key] = ['zone_no'=>$zoneNo, 'zone_label'=>trim((string)($cell['zone_label'] ?? '')), 'currency'=>$currency];
            }
        }
        $orphanCell = null;
        if (count($zoneMeta) > 1 && count($linked) === 1) {
            $zoneMeta = $this->linkedZoneMetadata($zoneMeta, $linked[0], $line);
        }
        if (count($zoneMeta) > 1) {
            $this->reviewLine($report, 'ambiguous_saved_zone', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        // An existing link in the selected snapshot is checked below. Obsolete
        // orphan copies must not override it or supply replacement values.
        $orphanCandidates = $linked ? [] : ($orphanCellsByLine[$lineId] ?? []);
        if (count($orphanCandidates) > 1) {
            $this->reviewLine($report, 'duplicate_orphan_line_link', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        if (count($orphanCandidates) === 1) {
            if (count($orphanMatrixSourcesByBlock[$blockId] ?? []) !== 1) {
                $this->reviewLine($report, 'ambiguous_orphan_matrix_source', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            $candidate = $orphanCandidates[0];
            $candidateLabel = trim((string)($candidate['zone_label'] ?? ''));
            $lineLabel = trim((string)($line['to_text'] ?? ''));
            $candidateCurrency = strtoupper(trim((string)($candidate['currency'] ?? '')));
            $candidateZoneNo = (int)($candidate['zone_no'] ?? 0);
            $conflicts = [];
            if ((int)($candidate['source_zone_id'] ?? 0) !== $zoneId
                || $candidateLabel === ''
                || $candidateLabel !== $lineLabel
                || $candidateZoneNo < 1
                || !preg_match('/^[A-Z]{3}$/D', $candidateCurrency)) {
                $conflicts[] = 'zone';
            }
            if (!$this->samePrice($candidate['price'] ?? null, $line['net_price'] ?? null)) {
                $conflicts[] = 'price';
            }
            if ($zoneMeta) {
                $existingZone = array_values($zoneMeta)[0];
                if ((int)$existingZone['zone_no'] !== $candidateZoneNo
                    || trim((string)$existingZone['zone_label']) !== $candidateLabel
                    || strtoupper(trim((string)$existingZone['currency'])) !== $candidateCurrency) {
                    $conflicts[] = 'zone';
                }
            }
            if ($conflicts) {
                $this->reviewLine($report, 'conflicting_orphan_line_link', $offer, $blockId, $lineId, $matrixId, $conflicts);
                return;
            }
            $orphanCell = $candidate;
            if (!$zoneMeta) {
                $zoneMeta[$candidateZoneNo.'|'.$candidateLabel.'|'.$candidateCurrency] = [
                    'zone_no'=>$candidateZoneNo,
                    'zone_label'=>$candidateLabel,
                    'currency'=>$candidateCurrency,
                ];
            }
        }
        if (count($zoneMeta) !== 1) {
            $this->reviewLine($report, 'missing_saved_zone', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        $zone = array_values($zoneMeta)[0];

        $row = $matchingRows[0] ?? null;
        if (count($linked) === 1) {
            $cell = $linked[0];
            $linkedRowId = (int)($cell['offer_matrix_row_id'] ?? 0);
            $conflicts = [];
            if ((int)($cell['source_zone_id'] ?? 0) !== $zoneId) { $conflicts[] = 'zone'; }
            if (!$this->samePrice($cell['price'] ?? null, $line['net_price'] ?? null)) { $conflicts[] = 'price'; }

            if ($row !== null && $linkedRowId !== (int)$row['id']) {
                if (!$conflicts) {
                    $targetCells = array_values(array_filter($matrixCells, static fn(array $candidate): bool =>
                        (int)($candidate['offer_matrix_row_id'] ?? 0) === (int)$row['id']
                        && (
                            (int)($candidate['source_zone_id'] ?? 0) === $zoneId
                            || (int)($candidate['zone_no'] ?? 0) === (int)($cell['zone_no'] ?? 0)
                        )
                    ));
                    if ($targetCells) {
                        $this->reviewLine($report, 'duplicate_row_zone_cell', $offer, $blockId, $lineId, $matrixId);
                        return;
                    }
                    $this->repairableLine($report, 'relink_matrix_row', $offer, $blockId, $lineId, $matrixId);
                    if ($apply) {
                        $update = $this->pdo->prepare(
                            'UPDATE offer_freight_matrix_cells SET offer_matrix_row_id=:row,updated_at=NOW() '
                            .'WHERE id=:id AND offer_matrix_id=:matrix AND offer_matrix_row_id=:old_row AND source_offer_line_id=:line'
                        );
                        $update->execute([
                            ':row'=>(int)$row['id'], ':id'=>(int)$cell['id'], ':matrix'=>$matrixId,
                            ':old_row'=>$linkedRowId, ':line'=>$lineId,
                        ]);
                        if ($update->rowCount() !== 1) {
                            throw new RuntimeException('Matrixzeilen-Verknüpfung wurde parallel geändert.');
                        }
                        $report['cell_rows_relinked']++;
                        $report['lines_repaired']++;
                    }
                    $this->markCellRow($cellsByMatrix[$matrixId], (int)$cell['id'], (int)$row['id']);
                    return;
                }
                array_unshift($conflicts, 'matrix_row_link');
            } elseif ($row === null) {
                $linkedRow = $this->rowById($matrixRows, $linkedRowId);
                if ($linkedRow === null) {
                    $conflicts[] = 'matrix_row_not_found';
                } else {
                    $rowConflicts = $this->savedRowConflicts($linkedRow, $line);
                    if ($rowConflicts) {
                        $conflicts[] = 'matrix_row_link';
                        array_push($conflicts, ...$rowConflicts);
                    } elseif ($priceRowId > 0 && (int)($linkedRow['source_price_row_id'] ?? 0) !== $priceRowId) {
                        // The stable offer-owned line/cell link and its saved values are
                        // authoritative. A later tariff-row replacement may leave only
                        // this historical source reference stale without affecting the PDF.
                        $report['lines_with_stale_source_row_reference']++;
                    }
                }
            }

            if ($conflicts) {
                $this->reviewLine($report, 'conflicting_line_link', $offer, $blockId, $lineId, $matrixId, $conflicts);
                return;
            }
            $report['lines_complete']++;
            return;
        }
        if ($row === null) {
            if ($priceRowId < 1) {
                $this->reviewLine($report, 'missing_saved_matrix_row', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            $label = trim((string)($line['from_text'] ?? $line['route_label'] ?? ''));
            if ($label === '' || mb_strlen($label) > 255) {
                $this->reviewLine($report, 'missing_saved_row_label', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            $cellLabel = trim((string)($line['to_text'] ?? '')) ?: $zone['zone_label'];
            if (mb_strlen($cellLabel) > 120 || !$this->validPrice($line['net_price'] ?? null)) {
                $this->reviewLine($report, 'invalid_saved_cell_value', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            $row = [
                'id'=>$this->virtualId--,
                'offer_matrix_id'=>$matrixId,
                'source_price_row_id'=>$priceRowId,
                'row_label'=>$label,
                'pallet_count'=>(int)($line['pallet_count'] ?? 0) ?: null,
                'sort_order'=>(int)($line['sort_order'] ?? 100),
            ];
            if ($apply) {
                $insert = $this->pdo->prepare(
                    'INSERT INTO offer_freight_matrix_rows '
                    .'(offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at,updated_at) '
                    .'VALUES (:matrix,:source,:label,:pallets,:sort,NOW(),NOW())'
                );
                $insert->execute([
                    ':matrix'=>$matrixId, ':source'=>$priceRowId, ':label'=>$label,
                    ':pallets'=>$row['pallet_count'], ':sort'=>$row['sort_order'],
                ]);
                $row['id'] = $this->insertIdForTable('offer_freight_matrix_rows');
                if ((int)$row['id'] < 1) {
                    throw new RuntimeException('Gespeicherte Matrixzeile konnte nicht angelegt werden.');
                }
                $report['rows_created']++;
            }
            $rowsByMatrix[$matrixId][] = $row;
            if ($orphanCell !== null) {
                $this->repairableLine($report, 'create_missing_row_and_adopt_orphan_cell', $offer, $blockId, $lineId, $matrixId);
                $cellsByMatrix[$matrixId][] = $this->adoptOrphanCell($report, $line, $orphanCell, $matrixId, (int)$row['id'], $zoneId, $apply);
            } else {
                $this->repairableLine($report, 'create_missing_row_and_cell', $offer, $blockId, $lineId, $matrixId);
                $cellsByMatrix[$matrixId][] = $this->createCell($report, $line, $zone, $cellLabel, $matrixId, (int)$row['id'], $zoneId, $apply);
            }
            return;
        }
        $rowId = (int)$row['id'];

        $target = array_values(array_filter($matrixCells, static fn(array $cell): bool =>
            (int)($cell['offer_matrix_row_id'] ?? 0) === $rowId && (int)($cell['source_zone_id'] ?? 0) === $zoneId
        ));
        if (count($target) > 1) {
            $this->reviewLine($report, 'duplicate_row_zone_cell', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        if (count($target) === 1) {
            $cell = $target[0];
            if ((int)($cell['source_offer_line_id'] ?? 0) > 0) {
                $this->reviewLine($report, 'cell_linked_to_other_line', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            if (!$this->samePrice($cell['price'] ?? null, $line['net_price'] ?? null)) {
                $this->reviewLine($report, 'saved_price_mismatch', $offer, $blockId, $lineId, $matrixId);
                return;
            }
            $this->repairableLine($report, 'link_existing_cell', $offer, $blockId, $lineId, $matrixId);
            if ($apply) {
                $update = $this->pdo->prepare(
                    'UPDATE offer_freight_matrix_cells SET source_offer_line_id=:line,updated_at=NOW() '
                    .'WHERE id=:id AND offer_matrix_id=:matrix AND (source_offer_line_id IS NULL OR source_offer_line_id=0)'
                );
                $update->execute([':line'=>$lineId, ':id'=>(int)$cell['id'], ':matrix'=>$matrixId]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Matrixzelle wurde parallel geändert.');
                }
                $report['cells_linked']++;
                $report['lines_repaired']++;
            }
            $this->markCellLinked($cellsByMatrix[$matrixId], (int)$cell['id'], $lineId);
            return;
        }

        $label = trim((string)($line['to_text'] ?? '')) ?: $zone['zone_label'];
        if (mb_strlen($label) > 120 || !$this->validPrice($line['net_price'] ?? null)) {
            $this->reviewLine($report, 'invalid_saved_cell_value', $offer, $blockId, $lineId, $matrixId);
            return;
        }
        if ($orphanCell !== null) {
            $this->repairableLine($report, 'adopt_orphan_cell', $offer, $blockId, $lineId, $matrixId);
            $cellsByMatrix[$matrixId][] = $this->adoptOrphanCell($report, $line, $orphanCell, $matrixId, $rowId, $zoneId, $apply);
        } else {
            $this->repairableLine($report, 'create_missing_cell', $offer, $blockId, $lineId, $matrixId);
            $cellsByMatrix[$matrixId][] = $this->createCell($report, $line, $zone, $label, $matrixId, $rowId, $zoneId, $apply);
        }
    }

    private function recoverLegacyRows(array &$report, array $matrix, array $plan, bool $apply): array
    {
        $processed = [];
        foreach ($plan as $group) {
            $rowId = $this->virtualId--;
            if ($apply) {
                $insert = $this->pdo->prepare(
                    'INSERT INTO offer_freight_matrix_rows '
                    .'(offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at,updated_at) '
                    .'VALUES (:matrix,NULL,:label,:pallets,:sort,NOW(),NOW())'
                );
                $insert->execute([
                    ':matrix'=>(int)$matrix['id'], ':label'=>$group['identity'][0],
                    ':pallets'=>$group['identity'][1], ':sort'=>$group['sort'],
                ]);
                $rowId = $this->insertIdForTable('offer_freight_matrix_rows');
                if ($rowId < 1) { throw new RuntimeException('Historische Matrixzeile konnte nicht angelegt werden.'); }
                $report['rows_created']++;
            }
            foreach ($group['cells'] as $entry) {
                $line = $entry['line'];
                $this->repairableLine($report, 'create_missing_row_and_adopt_orphan_cell',
                    (int)$line['offer_id'], (int)$line['block_instance_id'], (int)$line['id'], (int)$matrix['id']);
                $this->adoptOrphanCell($report, $line, $entry['cell'], (int)$matrix['id'], $rowId, (int)$line['zone_id'], $apply);
                $processed[(int)$line['id']] = true;
            }
        }
        return $processed;
    }

    private function linkedZoneMetadata(array $variants, array $cell, array $line): array
    {
        $number = (int)($cell['zone_no'] ?? 0);
        $label = trim((string)($cell['zone_label'] ?? ''));
        $currency = strtoupper(trim((string)($cell['currency'] ?? '')));
        if ($number < 1 || (int)($cell['source_zone_id'] ?? 0) !== (int)($line['zone_id'] ?? 0)
            || $label === '' || $label !== trim((string)($line['to_text'] ?? ''))
            || !preg_match('/^[A-Z]{3}$/D', $currency)) {
            return $variants;
        }
        // Legacy snapshots also stored cell-specific loading-unit captions in
        // zone_label. Only accept the known "Zone N · ..." family, with the
        // exact caption proven by this line's own cell. Never guess for gaps.
        foreach ($variants as $variant) {
            if ((int)$variant['zone_no'] !== $number || $variant['currency'] !== $currency
                || !preg_match('/^Zone '.$number.'(?: · .+)?$/uD', $variant['zone_label'])) {
                return $variants;
            }
        }
        return [['zone_no'=>$number, 'zone_label'=>$label, 'currency'=>$currency]];
    }

    private function adoptOrphanCell(
        array &$report,
        array $line,
        array $orphanCell,
        int $matrixId,
        int $rowId,
        int $zoneId,
        bool $apply
    ): array {
        $cell = $orphanCell;
        $oldMatrixId = (int)($cell['offer_matrix_id'] ?? 0);
        $oldRowId = (int)($cell['offer_matrix_row_id'] ?? 0);
        $cellId = (int)($cell['id'] ?? 0);
        if ($oldMatrixId < 1 || $oldRowId < 1 || $cellId < 1) {
            throw new DomainException('Ungültige verwaiste Matrixzelle.');
        }
        if ($apply) {
            $update = $this->pdo->prepare(
                'UPDATE offer_freight_matrix_cells SET offer_matrix_id=:matrix,offer_matrix_row_id=:row,updated_at=NOW() '
                .'WHERE id=:id AND offer_matrix_id=:old_matrix AND offer_matrix_row_id=:old_row '
                .'AND source_offer_line_id=:line AND source_zone_id=:zone AND zone_no=:zone_no '
                .'AND zone_label=:zone_label AND price=:price AND currency=:currency '
                .'AND NOT EXISTS (SELECT 1 FROM offer_freight_matrices parent WHERE parent.id=:missing_parent)'
            );
            $update->execute([
                ':matrix'=>$matrixId,
                ':row'=>$rowId,
                ':id'=>$cellId,
                ':old_matrix'=>$oldMatrixId,
                ':old_row'=>$oldRowId,
                ':line'=>(int)$line['id'],
                ':zone'=>$zoneId,
                ':zone_no'=>(int)$cell['zone_no'],
                ':zone_label'=>(string)$cell['zone_label'],
                ':price'=>(string)$cell['price'],
                ':currency'=>(string)$cell['currency'],
                ':missing_parent'=>$oldMatrixId,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Verwaiste Matrixzelle wurde parallel geändert.');
            }
            $report['orphan_cells_adopted']++;
            $report['lines_repaired']++;
        }
        $cell['offer_matrix_id'] = $matrixId;
        $cell['offer_matrix_row_id'] = $rowId;
        return $cell;
    }

    private function createCell(
        array &$report,
        array $line,
        array $zone,
        string $label,
        int $matrixId,
        int $rowId,
        int $zoneId,
        bool $apply
    ): array {
        $cell = [
            'id'=>$this->virtualId--,
            'offer_matrix_id'=>$matrixId,
            'offer_matrix_row_id'=>$rowId,
            'source_zone_id'=>$zoneId,
            'source_offer_line_id'=>(int)$line['id'],
            'zone_no'=>$zone['zone_no'],
            'zone_label'=>$label,
            'price'=>$line['net_price'],
            'currency'=>$zone['currency'],
        ];
        if (!$apply) { return $cell; }
        $insert = $this->pdo->prepare(
            'INSERT INTO offer_freight_matrix_cells '
            .'(offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at) '
            .'VALUES (:matrix,:row,:zone,:line,:zone_no,:label,:price,:currency,NOW(),NOW())'
        );
        $insert->execute([
            ':matrix'=>$matrixId, ':row'=>$rowId, ':zone'=>$zoneId, ':line'=>(int)$line['id'],
            ':zone_no'=>$zone['zone_no'], ':label'=>$label, ':price'=>$line['net_price'], ':currency'=>$zone['currency'],
        ]);
        $cell['id'] = $this->insertIdForTable('offer_freight_matrix_cells');
        if ((int)$cell['id'] < 1) {
            throw new RuntimeException('Gespeicherte Matrixzelle konnte nicht angelegt werden.');
        }
        $report['cells_created']++;
        $report['lines_repaired']++;
        return $cell;
    }

    private function insertIdForTable(string $table): int
    {
        $id = method_exists($this->pdo, 'lastInsertIdForTable')
            ? $this->pdo->lastInsertIdForTable($table)
            : $this->pdo->lastInsertId();
        return (int)$id;
    }

    private function blockTariff(array $block): int
    {
        $json = trim((string)($block['data_json'] ?? ''));
        if ($json === '') {
            return 0;
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new DomainException('Ungültiger Tarifbezug.', 0, $error);
        }
        if (!is_array($data)) {
            throw new DomainException('Ungültiger Tarifbezug.');
        }
        $value = $data['freight_tariff_set_id'] ?? $data['tariff_set_id'] ?? $data['freight_matrix_id'] ?? $data['matrix_id'] ?? 0;
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return 0;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) {
            throw new DomainException('Ungültiger Tarifbezug.');
        }
        return (int)$id;
    }

    private static function newestMatrixFirst(array $a, array $b): int
    {
        $aStamp = (string)($a['updated_at'] ?? $a['created_at'] ?? '');
        $bStamp = (string)($b['updated_at'] ?? $b['created_at'] ?? '');
        return strcmp($bStamp, $aStamp) ?: ((int)$b['id'] <=> (int)$a['id']);
    }

    private function validPrice(mixed $value): bool
    {
        return is_scalar($value) && is_numeric((string)$value) && is_finite((float)$value) && abs((float)$value) <= 9999999999.99;
    }

    private function samePrice(mixed $a, mixed $b): bool
    {
        return $this->validPrice($a) && $this->validPrice($b) && round((float)$a, 2) === round((float)$b, 2);
    }

    private function rowById(array $rows, int $rowId): ?array
    {
        if ($rowId < 1) {
            return null;
        }
        foreach ($rows as $row) {
            if ((int)($row['id'] ?? 0) === $rowId) {
                return $row;
            }
        }
        return null;
    }

    private function savedRowConflicts(array $row, array $line): array
    {
        $conflicts = [];
        $lineLabel = trim((string)(($line['from_text'] ?? '') ?: ($line['route_label'] ?? '')));
        if ($lineLabel === '' || trim((string)($row['row_label'] ?? '')) !== $lineLabel) {
            $conflicts[] = 'row_label';
        }
        $linePallets = (int)($line['pallet_count'] ?? 0);
        if ($linePallets > 0 && (int)($row['pallet_count'] ?? 0) !== $linePallets) {
            $conflicts[] = 'pallet_count';
        }
        return $conflicts;
    }

    private function markCellLinked(array &$cells, int $cellId, int $lineId): void
    {
        foreach ($cells as &$cell) {
            if ((int)($cell['id'] ?? 0) === $cellId) {
                $cell['source_offer_line_id'] = $lineId;
                break;
            }
        }
        unset($cell);
    }

    private function markCellRow(array &$cells, int $cellId, int $rowId): void
    {
        foreach ($cells as &$cell) {
            if ((int)($cell['id'] ?? 0) === $cellId) {
                $cell['offer_matrix_row_id'] = $rowId;
                break;
            }
        }
        unset($cell);
    }

    private function reviewLine(array &$report, string $code, int $offer, int $block, int $line, int $matrix = 0, array $details = []): void
    {
        $report['lines_review_required']++;
        $this->issue($report, $code, 'line', $offer, $block, $line, $matrix, $details);
    }

    private function repairableLine(array &$report, string $code, int $offer, int $block, int $line, int $matrix): void
    {
        $report['lines_repairable']++;
        $report['repair_candidates'][] = [
            'code'=>$code,
            'offer_id'=>$offer,
            'block_instance_id'=>$block,
            'line_id'=>$line,
            'matrix_id'=>$matrix,
        ];
    }

    private function issue(array &$report, string $code, string $entity, int $offer, int $block = 0, int $line = 0, int $matrix = 0, array $details = []): void
    {
        $report['issue_counts'][$code] = ($report['issue_counts'][$code] ?? 0) + 1;
        $issue = ['code'=>$code, 'entity'=>$entity, 'offer_id'=>$offer];
        if ($block > 0) { $issue['block_instance_id'] = $block; }
        if ($line > 0) { $issue['line_id'] = $line; }
        if ($matrix > 0) { $issue['matrix_id'] = $matrix; }
        $details = array_values(array_unique(array_intersect(['matrix_row_not_found','matrix_row_link','row_label','pallet_count','zone','price'], $details)));
        if ($details) { $issue['details'] = $details; }
        $report['issues'][] = $issue;
    }

    private function buildReviewGroups(array $issues): array
    {
        $groups = [];
        foreach ($issues as $issue) {
            $offerId = (int)($issue['offer_id'] ?? 0);
            $code = (string)($issue['code'] ?? '');
            if ($offerId < 1 || $code === '') {
                continue;
            }
            if (!isset($groups[$offerId])) {
                $groups[$offerId] = [
                    'offer_id'=>$offerId,
                    'issue_count'=>0,
                    'affected_line_count'=>0,
                    'object_issue_count'=>0,
                    'line_ids'=>[],
                    'codes'=>[],
                ];
            }
            if (!isset($groups[$offerId]['codes'][$code])) {
                $groups[$offerId]['codes'][$code] = [
                    'code'=>$code,
                    'issue_count'=>0,
                    'affected_line_count'=>0,
                    'object_issue_count'=>0,
                    'line_ids'=>[],
                ];
            }

            $groups[$offerId]['issue_count']++;
            $groups[$offerId]['codes'][$code]['issue_count']++;
            $lineId = (int)($issue['line_id'] ?? 0);
            if ($lineId > 0) {
                $groups[$offerId]['line_ids'][$lineId] = true;
                $groups[$offerId]['codes'][$code]['line_ids'][$lineId] = true;
            } else {
                $groups[$offerId]['object_issue_count']++;
                $groups[$offerId]['codes'][$code]['object_issue_count']++;
            }
        }

        foreach ($groups as &$group) {
            $group['affected_line_count'] = count($group['line_ids']);
            unset($group['line_ids']);
            foreach ($group['codes'] as &$codeGroup) {
                $codeGroup['affected_line_count'] = count($codeGroup['line_ids']);
                unset($codeGroup['line_ids']);
            }
            unset($codeGroup);
            $group['codes'] = array_values($group['codes']);
            usort($group['codes'], static fn(array $a, array $b): int =>
                ((int)$b['issue_count'] <=> (int)$a['issue_count'])
                ?: ((string)$a['code'] <=> (string)$b['code'])
            );
        }
        unset($group);

        $groups = array_values($groups);
        usort($groups, static fn(array $a, array $b): int =>
            ((int)$b['issue_count'] <=> (int)$a['issue_count'])
            ?: ((int)$a['offer_id'] <=> (int)$b['offer_id'])
        );
        return $groups;
    }

    private function buildRepairGroups(array $candidates): array
    {
        $groups = [];
        foreach ($candidates as $candidate) {
            $offerId = (int)($candidate['offer_id'] ?? 0);
            $code = (string)($candidate['code'] ?? '');
            $lineId = (int)($candidate['line_id'] ?? 0);
            if ($offerId < 1 || $code === '' || $lineId < 1) {
                continue;
            }
            if (!isset($groups[$offerId])) {
                $groups[$offerId] = [
                    'offer_id'=>$offerId,
                    'repair_count'=>0,
                    'line_ids'=>[],
                    'codes'=>[],
                ];
            }
            if (!isset($groups[$offerId]['codes'][$code])) {
                $groups[$offerId]['codes'][$code] = [
                    'code'=>$code,
                    'repair_count'=>0,
                    'line_ids'=>[],
                ];
            }
            $groups[$offerId]['repair_count']++;
            $groups[$offerId]['line_ids'][$lineId] = true;
            $groups[$offerId]['codes'][$code]['repair_count']++;
            $groups[$offerId]['codes'][$code]['line_ids'][$lineId] = true;
        }

        foreach ($groups as &$group) {
            $group['affected_line_count'] = count($group['line_ids']);
            unset($group['line_ids']);
            foreach ($group['codes'] as &$codeGroup) {
                $codeGroup['affected_line_count'] = count($codeGroup['line_ids']);
                unset($codeGroup['line_ids']);
            }
            unset($codeGroup);
            $group['codes'] = array_values($group['codes']);
            usort($group['codes'], static fn(array $a, array $b): int =>
                ((int)$b['repair_count'] <=> (int)$a['repair_count'])
                ?: ((string)$a['code'] <=> (string)$b['code'])
            );
        }
        unset($group);

        $groups = array_values($groups);
        usort($groups, static fn(array $a, array $b): int =>
            ((int)$b['repair_count'] <=> (int)$a['repair_count'])
            ?: ((int)$a['offer_id'] <=> (int)$b['offer_id'])
        );
        return $groups;
    }

    private function groupById(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) { $result[(int)$row['id']] = $row; }
        return $result;
    }

    private function groupByOffer(array $rows): array
    {
        return $this->groupBy($rows, 'offer_id');
    }

    private function groupByOfferAndId(array $rows): array
    {
        $result = [];
        foreach ($rows as $row) { $result[(int)$row['offer_id']][(int)$row['id']] = $row; }
        return $result;
    }

    private function groupBy(array $rows, string $field): array
    {
        $result = [];
        foreach ($rows as $row) { $result[(int)$row[$field]][] = $row; }
        return $result;
    }
}
