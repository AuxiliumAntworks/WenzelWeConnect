<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;

use PDO;
use Throwable;

/** Copies tariffs into offer-owned lines and synchronizes matrix snapshots. */
final class OfferFreightMatrixService
{
    public static function rebuildLineSort(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0): void {
        if ($offerId <= 0 || $tariffSetId <= 0) { return; }
        $whereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : '';
        $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
        $sql = 'SELECT l.id FROM offer_freight_tariff_lines l
                LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id
                LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id
                WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$whereBlock.'
                ORDER BY COALESCE(r.sort_order,1000), r.row_label, COALESCE(z.sort_order,z.zone_number,1000), l.id';
        $stmt = $pdo->prepare($sql); $stmt->execute($params);
        $upd = $pdo->prepare('UPDATE offer_freight_tariff_lines SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
        $sort = 10;
        foreach ($stmt->fetchAll() as $line) { $upd->execute([':sort_order'=>$sort, ':id'=>(int)$line['id'], ':offer_id'=>$offerId]); $sort += 10; }
    }

    public static function lineCount(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0): int {
        if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
        $whereBlock = $blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL';
        $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id'.$whereBlock);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public static function syncSnapshot(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId, ?int $actorId): int {
        if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
        \App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) { return 0; }
        try {
            $tenantStmt = $pdo->prepare('SELECT tenant_id FROM offers WHERE id=:id LIMIT 1');
            $tenantStmt->execute([':id'=>$offerId]);
            $tenantId = (int)($tenantStmt->fetchColumn() ?: 0);
            if ($tenantId <= 0) { return 0; }
            $setStmt = $pdo->prepare('SELECT s.*, '.\App\Services\FreightMatrixOwnership::zoneSelect($pdo).' FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
            $setStmt->execute([':id'=>$tariffSetId]);
            $set = $setStmt->fetch() ?: [];
            if (!$set) { return 0; }
            $basis = $blockInstanceId > 0 ? \App\Services\OfferBlockInstanceService::data($pdo, $blockInstanceId) : [];
            $zoneCountStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=:id');
            $zoneCountStmt->execute([':id'=>$tariffSetId]);
            $zoneCount = (int)$zoneCountStmt->fetchColumn();
            $name = trim((string)($basis['freight_matrix_basis_name'] ?? ''));
            if ($name === '') { $name = \App\Services\FreightMatrixFormatService::generatedMatrixName($set, [
                'country_code'=>$basis['freight_matrix_basis_country_code'] ?? null,
                'pallet_type_name'=>$basis['freight_matrix_basis_pallet_type_name'] ?? null,
                'weight_from'=>$basis['freight_matrix_basis_weight_from'] ?? null,
                'weight_to'=>$basis['freight_matrix_basis_weight_to'] ?? null,
                'height_cm'=>$basis['freight_matrix_basis_pallet_height_cm'] ?? null,
                'stackable'=>$basis['freight_matrix_basis_stackable'] ?? null,
            ], $zoneCount); }
            $whereBlock = $blockInstanceId > 0 ? 'block_instance_id=:block_instance_id' : 'block_instance_id IS NULL';
            $find = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer_id AND source_tariff_set_id=:set_id AND '.$whereBlock.' ORDER BY id DESC LIMIT 1');
            $findParams = [':offer_id'=>$offerId, ':set_id'=>$tariffSetId];
            if ($blockInstanceId > 0) { $findParams[':block_instance_id'] = $blockInstanceId; }
            $find->execute($findParams);
            $matrixId = (int)($find->fetchColumn() ?: 0);
            $data = [
                ':tenant_id'=>$tenantId,
                ':offer_id'=>$offerId,
                ':block_instance_id'=>$blockInstanceId ?: null,
                ':source_tariff_set_id'=>$tariffSetId,
                ':zone_model_id'=>(int)($basis['freight_matrix_basis_zone_model_id'] ?? $set['zone_model_id'] ?? 0) ?: null,
                ':name'=>$name,
                ':origin_label'=>trim((string)($set['country_code'] ?? '')),
                ':destination_label'=>trim((string)($basis['freight_matrix_basis_country_scope'] ?? $set['country_scope'] ?? $set['country_code'] ?? '')),
                ':load_unit_code'=>trim((string)($basis['freight_matrix_basis_pallet_type_code'] ?? $set['pallet_type_code'] ?? $set['loading_equipment_code'] ?? '')),
                ':load_unit_name'=>trim((string)($basis['freight_matrix_basis_pallet_type_name'] ?? $set['pallet_type_name'] ?? $set['loading_equipment_name'] ?? '')),
                ':weight_from_kg'=>\App\Services\FreightMatrixParser::decimalOrNull($basis['freight_matrix_basis_weight_from'] ?? $set['max_weight_from_kg'] ?? null),
                ':weight_to_kg'=>\App\Services\FreightMatrixParser::decimalOrNull($basis['freight_matrix_basis_weight_to'] ?? $set['max_weight_to_kg'] ?? $set['max_weight_kg'] ?? null),
                ':height_cm'=>\App\Services\FreightMatrixParser::decimalOrNull($basis['freight_matrix_basis_pallet_height_cm'] ?? $set['pallet_height_cm'] ?? null),
                ':stackable'=>trim((string)($basis['freight_matrix_basis_stackable'] ?? $set['stackable'] ?? $set['is_stackable'] ?? '')),
                ':price_basis'=>trim((string)($set['tariff_basis'] ?? '')),
                ':currency'=>'EUR',
                ':valid_from'=>trim((string)($basis['freight_matrix_basis_valid_from'] ?? $set['valid_from'] ?? '')) ?: null,
                ':valid_to'=>trim((string)($basis['freight_matrix_basis_valid_to'] ?? $set['valid_to'] ?? '')) ?: null,
                ':updated_by'=>$actorId,
            ];
            if ($matrixId > 0) {
                // The existing snapshot keeps its block/source identity; these values
                // have no placeholders in the UPDATE and must not be bound to it.
                unset($data[':block_instance_id'], $data[':source_tariff_set_id']);
                $data[':id'] = $matrixId;
                $pdo->prepare('UPDATE offer_freight_matrices SET tenant_id=:tenant_id,zone_model_id=:zone_model_id,name=:name,origin_label=:origin_label,destination_label=:destination_label,load_unit_code=:load_unit_code,load_unit_name=:load_unit_name,weight_from_kg=:weight_from_kg,weight_to_kg=:weight_to_kg,height_cm=:height_cm,stackable=:stackable,price_basis=:price_basis,currency=:currency,valid_from=:valid_from,valid_to=:valid_to,is_customized=1,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')->execute($data);
            } else {
                $data[':created_by'] = $actorId;
                $pdo->prepare('INSERT INTO offer_freight_matrices (tenant_id,offer_id,block_instance_id,source_tariff_set_id,zone_model_id,name,origin_label,destination_label,load_unit_code,load_unit_name,weight_from_kg,weight_to_kg,height_cm,stackable,price_basis,currency,valid_from,valid_to,is_customized,created_by,updated_by,created_at,updated_at) VALUES (:tenant_id,:offer_id,:block_instance_id,:source_tariff_set_id,:zone_model_id,:name,:origin_label,:destination_label,:load_unit_code,:load_unit_name,:weight_from_kg,:weight_to_kg,:height_cm,:stackable,:price_basis,:currency,:valid_from,:valid_to,1,:created_by,:updated_by,NOW(),NOW())')->execute($data);
                $matrixId = (int)($pdo instanceof \App\Core\AuditedPDO && $pdo->auditEnabled()
                    ? $pdo->lastInsertIdForTable('offer_freight_matrices') : $pdo->lastInsertId());
            }
            if ($matrixId <= 0) { return 0; }
            FreightMatrixImportPriceBasis::snapshot($pdo,$matrixId,$set);
            if (!empty($set['parcel_country_layout'])) {
                $pdo->prepare('UPDATE offer_freight_matrices SET parcel_country_layout=:layout WHERE id=:id AND offer_id=:offer')->execute([':layout'=>$set['parcel_country_layout'],':id'=>$matrixId,':offer'=>$offerId]);
            }
            $pdo->prepare('DELETE FROM offer_freight_matrix_cells WHERE offer_matrix_id=:id')->execute([':id'=>$matrixId]);
            $pdo->prepare('DELETE FROM offer_freight_matrix_rows WHERE offer_matrix_id=:id')->execute([':id'=>$matrixId]);
            $lineWhereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
            $lineParams = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
            if ($blockInstanceId > 0) { $lineParams[':block_instance_id'] = $blockInstanceId; }
            // Nutzerauftrag 09.11.2026: the row hint is copied into the offer snapshot once both columns exist (migration 491).
            $copyHints = FreightMatrixRowHint::ready($pdo) && FreightMatrixRowHint::snapshotReady($pdo);
            $lineStmt = $pdo->prepare('SELECT l.*, z.zone_number, z.zone_name, r.row_label AS master_row_label, r.sort_order AS row_sort_order'.($copyHints ? ', r.hint_text AS master_hint_text' : '').' FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$lineWhereBlock.' ORDER BY COALESCE(r.sort_order,l.sort_order), l.price_row_id, COALESCE(z.sort_order,z.zone_number), l.id');
            $lineStmt->execute($lineParams);
            $snapshotLines = $lineStmt->fetchAll();
            // Nutzerentscheidung 12.11.2026: an offer-owned hint (migration 502) wins over the master row hint.
            $hintByRow = $copyHints ? OfferFreightRowHint::byRow($snapshotLines) : [];
            $rowMap = [];
            $insertRow = $pdo->prepare('INSERT INTO offer_freight_matrix_rows (offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order'.($copyHints ? ',hint_text' : '').',created_at,updated_at) VALUES (:matrix_id,:source_price_row_id,:row_label,:pallet_count,:sort_order'.($copyHints ? ',:hint_text' : '').',NOW(),NOW())');
            $insertCell = $pdo->prepare('INSERT INTO offer_freight_matrix_cells (offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at) VALUES (:matrix_id,:row_id,:source_zone_id,:source_offer_line_id,:zone_no,:zone_label,:price,:currency,NOW(),NOW())');
            foreach ($snapshotLines as $line) {
                $sourceRowId = (int)($line['price_row_id'] ?? 0);
                if ($sourceRowId <= 0) { continue; }
                if (!isset($rowMap[$sourceRowId])) {
                    $rowLabel = trim((string)($line['from_text'] ?: $line['master_row_label'] ?: $line['route_label'] ?: ('Zeile '.$sourceRowId)));
                    $rowParams = [
                        ':matrix_id'=>$matrixId,
                        ':source_price_row_id'=>$sourceRowId,
                        ':row_label'=>$rowLabel,
                        ':pallet_count'=>(int)($line['pallet_count'] ?? 0) ?: null,
                        ':sort_order'=>(int)($line['row_sort_order'] ?? $line['sort_order'] ?? 100),
                    ];
                    if ($copyHints) {
                        $hint = $hintByRow[$sourceRowId] ?? '';
                        $rowParams[':hint_text'] = $hint !== '' ? $hint : null;
                    }
                    $insertRow->execute($rowParams);
                    // Audit inserts change the connection-wide ID; use the captured business-row ID.
                    $rowMap[$sourceRowId] = (int)($pdo instanceof \App\Core\AuditedPDO && $pdo->auditEnabled()
                        ? $pdo->lastInsertIdForTable('offer_freight_matrix_rows') : $pdo->lastInsertId());
                }
                $insertCell->execute([
                    ':matrix_id'=>$matrixId,
                    ':row_id'=>$rowMap[$sourceRowId],
                    ':source_zone_id'=>(int)($line['zone_id'] ?? 0) ?: null,
                    ':source_offer_line_id'=>(int)$line['id'],
                    ':zone_no'=>(int)($line['zone_number'] ?? 0),
                    ':zone_label'=>trim((string)($line['zone_name'] ?? '')),
                    ':price'=>(float)($line['net_price'] ?? 0),
                    ':currency'=>'EUR',
                ]);
            }
            return $matrixId;
        } catch (Throwable $e) {
            error_log('offer freight matrix snapshot sync failed: '.$e->getMessage());
            return 0;
        }
    }

    public static function materialize(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId, ?int $actorId, bool $replaceExisting = false): int {
        if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
        if (!$replaceExisting && self::lineCount($pdo, $offerId, $tariffSetId, $blockInstanceId) > 0) { return 0; }

        $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id AND is_active=1 LIMIT 1');
        $stmt->execute([':id'=>$tariffSetId]);
        $matrixSet = $stmt->fetch();
        if (!$matrixSet) { return 0; }

        if ($replaceExisting) {
            if ($blockInstanceId > 0) {
                $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND block_instance_id=:block_instance_id')->execute([':offer_id'=>$offerId, ':block_instance_id'=>$blockInstanceId]);
            } else {
                $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND block_instance_id IS NULL')->execute([':offer_id'=>$offerId]);
            }
        }

        $stmt = $pdo->prepare('SELECT r.id AS row_id, r.pallet_count, r.weight_from_kg, r.weight_to_kg, r.row_label, r.info_text, r.sort_order AS row_sort, z.id AS zone_id, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort, p.net_price, p.currency
            FROM freight_tariff_prices p
            JOIN freight_tariff_price_rows r ON r.id=p.price_row_id
            JOIN freight_tariff_zones z ON z.id=p.zone_id
            WHERE p.tariff_set_id=:set_id
            ORDER BY r.sort_order, r.row_label, z.sort_order, z.zone_number');
        $stmt->execute([':set_id'=>$tariffSetId]);
        $cells = $stmt->fetchAll();
        if (!$cells) { return 0; }

        $insert = $pdo->prepare('INSERT INTO offer_freight_tariff_lines
            (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, pallet_count, route_label, from_text, to_text, net_price, quantity, net_total, note, sort_order, created_by, updated_by, created_at, updated_at)
            VALUES
            (:offer_id, :block_instance_id, :tariff_set_id, :zone_id, :price_row_id, :pallet_count, :route_label, :from_text, :to_text, :net_price, 1.000, :net_price_total, :note, :sort_order, :created_by, :updated_by, NOW(), NOW())');

        $sort = 10;
        $inserted = 0;
        $weightText = trim((string)($matrixSet['max_weight_from_kg'] ?? '0')).'–'.trim((string)($matrixSet['max_weight_to_kg'] ?? $matrixSet['max_weight_kg'] ?? '')).' kg';
        $palletText = trim((string)($matrixSet['pallet_type_name'] ?? $matrixSet['tariff_basis'] ?? 'Palette'));
        foreach ($cells as $cell) {
            $label = 'Frachtkosten '.$matrixSet['country_code'].' · '.$cell['zone_name'];
            $fromText = trim((string)$cell['row_label']);
            $toText = trim((string)$cell['zone_name']);
            $insert->execute([
                ':offer_id'=>$offerId,
                ':block_instance_id'=>$blockInstanceId ?: null,
                ':tariff_set_id'=>$tariffSetId,
                ':zone_id'=>(int)$cell['zone_id'],
                ':price_row_id'=>(int)$cell['row_id'],
                ':pallet_count'=>(int)$cell['pallet_count'],
                ':route_label'=>$label,
                ':from_text'=>$fromText,
                ':to_text'=>$toText,
                ':net_price'=>(float)$cell['net_price'],
                ':net_price_total'=>(float)$cell['net_price'],
                ':note'=>trim((string)($cell['info_text'] ?? '')) ?: ($replaceExisting ? 'Aus kompletter Frachtkosten-Matrix ins Angebot übernommen.' : 'Automatisch im Angebot gespeicherte Frachtkostentabelle.'),
                ':sort_order'=>$sort,
                ':created_by'=>$actorId,
                ':updated_by'=>$actorId,
            ]);
            $sort += 10;
            $inserted++;
        }
        if ($blockInstanceId > 0) {
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_tariff_set_id', $tariffSetId);

            // Länge und Breite gehören zum Angebotsbaustein. Bereits dort erfasste
            // Werte dürfen beim Materialisieren nicht aus Matrix-/Lademittelstammdaten
            // überschrieben werden.
            $storedBlockData = \App\Services\OfferBlockInstanceService::data($pdo, $blockInstanceId);
            if ($replaceExisting && array_key_exists(OfferFreightLoadingUnits::DATA, $storedBlockData)) {
                OfferBlockInstanceService::setValue($pdo, $blockInstanceId, OfferFreightLoadingUnits::DATA, null);
            }
            $blockPalletLength = trim((string)(($storedBlockData['freight_matrix_basis_pallet_length_cm'] ?? '') ?: ($storedBlockData['freight_matrix_assistant_length_cm'] ?? '')));
            $blockPalletWidth = trim((string)(($storedBlockData['freight_matrix_basis_pallet_width_cm'] ?? '') ?: ($storedBlockData['freight_matrix_assistant_width_cm'] ?? '')));

            // v1027: Die Grunddaten der Angebotsmatrix werden beim Übernehmen als eigener
            // Snapshot im Angebotsbaustein gespeichert. Der PDF-Renderer verwendet danach
            // ausschließlich diese Angebotsdaten und keine später veränderten Stammdaten.
            $zoneModelId = (int)($matrixSet['zone_model_id'] ?? 0);
            $zoneModelName = '';
            if ($zoneModelId > 0 && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models')) {
                $zmStmt = $pdo->prepare('SELECT name FROM freight_zone_models WHERE id=:id LIMIT 1');
                $zmStmt->execute([':id'=>$zoneModelId]);
                $zoneModelName = trim((string)($zmStmt->fetchColumn() ?: ''));
            }
            // Nutzerauftrag 23.11.2026: angebotseigene Matrix ohne Zonenmodell führt den Namen als Kopie.
            if ($zoneModelName === '') { $zoneModelName = trim((string)($matrixSet['zone_model_name'] ?? '')); }
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_id', $zoneModelId > 0 ? (string)$zoneModelId : '');
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_name', $zoneModelName);
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_code', trim((string)(($matrixSet['pallet_type_code'] ?? '') ?: ($matrixSet['loading_equipment_code'] ?? ''))));
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_name', trim((string)(($matrixSet['pallet_type_name'] ?? '') ?: ($matrixSet['loading_equipment_name'] ?? ''))));
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_length_cm', $blockPalletLength);
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_width_cm', $blockPalletWidth);
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_height_cm', trim((string)($matrixSet['pallet_height_cm'] ?? '')));
            $snapshotStackable = trim((string)($matrixSet['stackable'] ?? $matrixSet['is_stackable'] ?? ''));
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_stackable', $snapshotStackable);
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_from', trim((string)($matrixSet['max_weight_from_kg'] ?? '')));
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_weight_to', trim((string)(($matrixSet['max_weight_to_kg'] ?? '') ?: ($matrixSet['max_weight_kg'] ?? ''))));
            \App\Services\OfferBlockInstanceService::setValue($pdo, $blockInstanceId, 'freight_matrix_basis_description', trim((string)($matrixSet['description'] ?? '')));
        }
        self::rebuildLineSort($pdo, $offerId, $tariffSetId, $blockInstanceId);
        return $inserted;
    }


    public static function rowsFromTariffSet(PDO $pdo, int $tariffSetId, ?int $blockInstanceId = null): array {
        if ($tariffSetId <= 0) { return []; }
        try {
            if (!FreightMatrixCatalogService::tariffReady($pdo)) { return []; }
            $stmt = $pdo->prepare('SELECT
                    NULL AS id,
                    NULL AS offer_id,
                    :block_instance_id AS block_instance_id,
                    p.tariff_set_id,
                    p.zone_id,
                    p.price_row_id,
                    r.pallet_count,
                    s.name AS tariff_name,
                    s.country_code,
                    s.country_scope,
                    s.pallet_type_code,
                    s.pallet_type_name,
                    s.pallet_height_cm,
                    s.max_weight_from_kg,
                    s.max_weight_to_kg,
                    s.max_weight_kg,
                    z.zone_name,
                    z.zone_number,
                    z.description AS zone_description,
                    z.sort_order AS zone_sort_order,
                    r.row_label,
                    r.sort_order AS row_sort_order,
                    p.net_price,
                    1.000 AS quantity,
                    p.net_price AS net_total,
                    p.currency,
                    p.created_at,
                    p.updated_at,
                    (z.sort_order * 1000 + r.sort_order) AS sort_order
                FROM freight_tariff_prices p
                JOIN freight_tariff_sets s ON s.id=p.tariff_set_id
                JOIN freight_tariff_zones z ON z.id=p.zone_id
                JOIN freight_tariff_price_rows r ON r.id=p.price_row_id
                WHERE p.tariff_set_id=:set_id
                ORDER BY z.sort_order, z.zone_number, r.sort_order, r.pallet_count');
            $stmt->execute([':set_id'=>$tariffSetId, ':block_instance_id'=>$blockInstanceId]);
            return $stmt->fetchAll();
        } catch (Throwable) { return []; }
    }
}
