<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

/** Reads offer-owned freight snapshots and prepares matrix data for PDF output. */
final class OfferFreightPdfDataService
{
    public static function cleanRowLabel(string $label, $palletCount = null, string $tariffBasis = ''): string {
        $label = trim($label);
        if (FreightMatrixShipmentTierService::isBound($label)) { return $label; }
        $tariffBasis = strtoupper(trim($tariffBasis));
        if ($tariffBasis === FreightMatrixCountryParcelStorage::BASIS) { return $label; }
        if ($tariffBasis === 'LDM') {
            if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/u', $label, $m)) {
                return number_format((float)str_replace(',', '.', $m[1]), 2, ',', '.');
            }
            if (is_numeric($palletCount) && (float)$palletCount > 0) {
                return number_format(((float)$palletCount) / 100, 2, ',', '.');
            }
            return '';
        }
        if ($label === '') {
            return ((int)$palletCount > 0) ? (string)(int)$palletCount : '';
        }
        // Importierte technische Zusätze wie "1 PAL · FP" oder "WP · FP" im Kunden-PDF entfernen.
        $first = trim(preg_split('/[·|]/u', $label)[0] ?? $label);
        $first = preg_replace('/\s*PAL(?:ETTE[N]?)?\s*$/iu', '', $first) ?? $first;
        $first = trim($first);
        if (strtoupper($first) === 'WP') { return 'WP'; }
        if (preg_match('/^\d+$/', $first)) { return (string)(int)$first; }
        if ((int)$palletCount > 0) { return (string)(int)$palletCount; }
        return $first;
    }

    public static function rowMode(string $label): string {
        $labelUpper = strtoupper($label);
        if (preg_match('/(^|[\s·|])VP($|[\s·|])/u', $labelUpper)) { return 'VP'; }
        if (preg_match('/(^|[\s·|])WP($|[\s·|])/u', $labelUpper)) { return 'WP'; }
        if (preg_match('/(^|[\s·|])FP($|[\s·|])/u', $labelUpper)) { return 'FP'; }
        return '';
    }

    public static function modeLabel(string $mode, string $rowLabel): string {
        if (strtoupper($rowLabel) === 'WP') { return 'jede weitere Palette'; }
        return match (strtoupper($mode)) {
            'VP' => 'Sendungspreis × Paletten',
            'WP' => 'jede weitere Palette',
            'FP' => 'Fixpreis pro Palette',
            default => '',
        };
    }

    public static function rowsForBlock(array $allFreightRows, array $block, array $blockData, int $offerId): array {
        $blockInstanceId = (int)($block['id'] ?? 0);
        if ($blockInstanceId <= 0) { return []; }

        $targetSetId = (int)($blockData['freight_tariff_set_id']
            ?? $blockData['tariff_set_id']
            ?? $blockData['freight_matrix_id']
            ?? $blockData['matrix_id']
            ?? 0);

        $pdo = Database::pdo();
        $customerMatrixRows = self::customerMatrixRows($pdo, $offerId, $blockInstanceId, $targetSetId);
        if ($customerMatrixRows) { return $customerMatrixRows; }

        // 1) Idealfall: Frachtzeilen sind direkt dem Baustein zugeordnet.
        $linked = [];
        foreach ($allFreightRows as $line) {
            $lineBlockId = (int)($line['block_instance_id'] ?? 0);
            if ($lineBlockId === $blockInstanceId) {
                $linked[] = $line;
            }
        }
        if ($linked) { return self::applyOfferMatrixRowLabels(Database::pdo(), $offerId, $blockInstanceId, $targetSetId, $linked); }

        // 2) Altbestand/Import: Zeilen haben block_instance_id NULL/0, aber dieselbe Matrix-ID.
        if ($targetSetId > 0) {
            $byMatrix = [];
            foreach ($allFreightRows as $line) {
                $lineBlockId = (int)($line['block_instance_id'] ?? 0);
                $lineSetId = (int)($line['tariff_set_id'] ?? 0);
                if (($lineBlockId <= 0 || $lineBlockId === $blockInstanceId) && $lineSetId === $targetSetId) {
                    $line['block_instance_id'] = $blockInstanceId;
                    $byMatrix[] = $line;
                }
            }
            if ($byMatrix) { return self::applyOfferMatrixRowLabels(Database::pdo(), $offerId, $blockInstanceId, $targetSetId, $byMatrix); }

            // Fehlende Angebotszeilen werden bewusst nicht aus globalen Alttarifen ergänzt.
            // Migration 239 materialisiert den Bestand einmalig und protokolliert Lücken.
        }

        // 4) Historische Angebote: genau ein Frachtbaustein, globale gespeicherte Zeilen ohne
        // block_instance_id. Diese wurden im Editor angezeigt und müssen im PDF sichtbar bleiben.
        $globalRows = [];
        foreach ($allFreightRows as $line) {
            if ((int)($line['block_instance_id'] ?? 0) <= 0) {
                $line['block_instance_id'] = $blockInstanceId;
                $globalRows[] = $line;
            }
        }
        return self::applyOfferMatrixRowLabels(Database::pdo(), $offerId, $blockInstanceId, $targetSetId, $globalRows);
    }

    public static function anyRowsForOffer(array $rows, array $blocks, int $offerId): array {
        $freightBlocks = [];
        foreach ($blocks as $block) {
            if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) { $freightBlocks[] = $block; }
        }
        if (count($freightBlocks) === 1) {
            $block = $freightBlocks[0];
            return self::rowsForBlock($rows['freight'] ?? [], $block, \App\Services\OfferBlockDataService::effectiveInstanceData($block), $offerId);
        }
        return [];
    }

    public static function hasAnyCandidate(array $rows, array $blocks): bool {
        return count(array_filter($blocks, static fn($block) => \App\Services\OfferBlockEditorRegistry::isFreightMatrix($block))) === 1
            && !empty($rows['freight']);
    }

    public static function mergeOfferBlockBasisData(PDO $pdo, int $blockInstanceId, array $blockData): array {
        if ($blockInstanceId <= 0) {
            return $blockData;
        }
        $stored = \App\Services\OfferBlockInstanceService::data($pdo, $blockInstanceId);
        if (!$stored) { return $blockData; }

        foreach ($stored as $key => $value) {
            $key = (string)$key;
            if (
                str_starts_with($key, 'freight_matrix_basis_')
                || in_array($key, ['freight_matrix_assistant_length_cm', 'freight_matrix_assistant_width_cm'], true)
                || in_array($key, ['freight_tariff_set_id', 'tariff_set_id', 'freight_matrix_id', 'matrix_id'], true)
            ) {
                $blockData[$key] = $value;
            }
        }
        foreach ([
            'freight_matrix_assistant_length_cm' => 'freight_matrix_basis_pallet_length_cm',
            'freight_matrix_assistant_width_cm' => 'freight_matrix_basis_pallet_width_cm',
        ] as $source => $target) {
            if (trim((string)($blockData[$target] ?? '')) === '' && trim((string)($blockData[$source] ?? '')) !== '') {
                $blockData[$target] = $blockData[$source];
            }
        }
        return $blockData;
    }

    public static function offerBasisData(PDO $pdo, int $offerId, int $blockInstanceId, array $blockData): array {
        // Für die PDF-Ausgabe gelten ausschließlich Bausteindaten und der unveränderliche
        // Angebotssnapshot. Globale Alttarife dürfen historische Angaben nicht ergänzen.
        $blockData = self::mergeOfferBlockBasisData($pdo, $blockInstanceId, $blockData);
        if ($offerId <= 0 || $blockInstanceId <= 0) {
            $setId = (int)($blockData['freight_tariff_set_id'] ?? $blockData['tariff_set_id'] ?? $blockData['freight_matrix_id'] ?? $blockData['matrix_id'] ?? 0);
            return $blockData;
        }
        $tariffSetId = (int)($blockData['freight_tariff_set_id'] ?? $blockData['tariff_set_id'] ?? $blockData['freight_matrix_id'] ?? $blockData['matrix_id'] ?? 0);
        try {
            if (!is_callable('App\\Core\\DatabaseSchema::cachedTableExists') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) {
                return $blockData;
            }
            $stmt = $pdo->prepare('SELECT * FROM offer_freight_matrices WHERE offer_id=:offer_id AND block_instance_id=:block_instance_id ORDER BY updated_at DESC, id DESC LIMIT 1');
            $stmt->execute([':offer_id' => $offerId, ':block_instance_id' => $blockInstanceId]);
            $matrix = $stmt->fetch() ?: [];
            if (!$matrix) {
                if ($tariffSetId > 0) {
                    // Altbestand: Angebotsmatrix wurde eventuell noch ohne block_instance_id,
                    // aber bereits mit offer_id + source_tariff_set_id gespeichert.
                    $fallback = $pdo->prepare('SELECT * FROM offer_freight_matrices WHERE offer_id=:offer_id AND source_tariff_set_id=:set_id AND (block_instance_id IS NULL OR block_instance_id=0) ORDER BY updated_at DESC, id DESC LIMIT 1');
                    $fallback->execute([':offer_id' => $offerId, ':set_id' => $tariffSetId]);
                    $matrix = $fallback->fetch() ?: [];
                }
            }
            if (!$matrix) { return $blockData; }
            $tariffSetId = (int)($matrix['source_tariff_set_id'] ?? $tariffSetId);

            $map = [
                'name' => 'freight_matrix_basis_name',
                'destination_label' => 'freight_matrix_basis_country_scope',
                'load_unit_code' => 'freight_matrix_basis_pallet_type_code',
                'load_unit_name' => 'freight_matrix_basis_pallet_type_name',
                'weight_from_kg' => 'freight_matrix_basis_weight_from',
                'weight_to_kg' => 'freight_matrix_basis_weight_to',
                'height_cm' => 'freight_matrix_basis_pallet_height_cm',
                'stackable' => 'freight_matrix_basis_stackable',
                'valid_from' => 'freight_matrix_basis_valid_from',
                'valid_to' => 'freight_matrix_basis_valid_to',
            ];
            foreach ($map as $source => $target) {
                $current = trim((string)($blockData[$target] ?? ''));
                $value = trim((string)($matrix[$source] ?? ''));
                if ($current === '' && $value !== '') {
                    $blockData[$target] = $value;
                }
            }
            // Nutzerauftrag 23.11.2026: Zonenmodell-Name als Kopie an der angebotseigenen Matrix; zentrales Zonenmodell
            // nur noch für Altbestand ohne Eigentum.
            $ownedZoneInfo = \App\Services\FreightMatrixOwnership::zoneInfo($pdo, (int)($matrix['source_tariff_set_id'] ?? 0));
            if ($ownedZoneInfo['owned']) {
                if (trim((string)($blockData['freight_matrix_basis_zone_model_name'] ?? '')) === '' && $ownedZoneInfo['zone_model_name'] !== '') {
                    $blockData['freight_matrix_basis_zone_model_name'] = $ownedZoneInfo['zone_model_name'];
                }
            } elseif (trim((string)($blockData['freight_matrix_basis_zone_model_name'] ?? '')) === '' && !empty($matrix['zone_model_id']) && is_callable('App\\Core\\DatabaseSchema::cachedTableExists') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models')) {
                $zm = $pdo->prepare('SELECT name FROM freight_zone_models WHERE id=:id LIMIT 1');
                $zm->execute([':id' => (int)$matrix['zone_model_id']]);
                $zoneModelName = trim((string)($zm->fetchColumn() ?: ''));
                if ($zoneModelName !== '') { $blockData['freight_matrix_basis_zone_model_name'] = $zoneModelName; }
            }
        } catch (Throwable $e) {
            error_log('freight pdf offer basis load failed: '.$e->getMessage());
        }
        return $blockData;
    }

    public static function customerMatrixId(PDO $pdo, int $offerId, int $blockInstanceId, int $tariffSetId): int {
        if ($offerId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) { return 0; }
        if ($blockInstanceId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer_id AND block_instance_id=:block_instance_id ORDER BY updated_at DESC, id DESC LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId, ':block_instance_id'=>$blockInstanceId]);
            $id = (int)($stmt->fetchColumn() ?: 0);
            if ($id > 0) { return $id; }
        }
        if ($tariffSetId > 0) {
            $stmt = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer_id AND source_tariff_set_id=:set_id AND (block_instance_id IS NULL OR block_instance_id=0 OR block_instance_id=:block_instance_id) ORDER BY block_instance_id DESC, updated_at DESC, id DESC LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId, ':set_id'=>$tariffSetId, ':block_instance_id'=>$blockInstanceId]);
            return (int)($stmt->fetchColumn() ?: 0);
        }
        return 0;
    }

    public static function customerMatrixRows(PDO $pdo, int $offerId, int $blockInstanceId, int $tariffSetId): array {
        if ($offerId <= 0) { return []; }
        try {
            \App\Services\OfferFreightMatrixSchemaService::ensure($pdo);
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_rows') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_cells')) {
                return [];
            }
            $matrixId = self::customerMatrixId($pdo, $offerId, $blockInstanceId, $tariffSetId);
            if ($matrixId <= 0) { return []; }

            $stmt = $pdo->prepare('SELECT
                    m.*,
                    r.id AS offer_matrix_row_id,
                    r.source_price_row_id,
                    r.row_label AS customer_row_label,
                    r.pallet_count AS customer_pallet_count,
                    r.sort_order AS customer_row_sort_order,'.(FreightMatrixRowHint::snapshotReady($pdo) ? '
                    r.hint_text AS customer_row_hint,' : '').'
                    c.source_zone_id,
                    c.source_offer_line_id,
                    c.zone_no,
                    c.zone_label AS customer_zone_label,
                    c.price,
                    c.currency AS cell_currency,
                    NULL AS source_zone_name,
                    c.zone_no AS source_zone_number,
                    NULL AS source_zone_description,
                    c.zone_no AS source_zone_sort_order,
                    m.name AS source_tariff_name,
                    m.origin_label AS source_country_code,
                    m.destination_label AS source_country_scope,
                    m.price_basis AS source_tariff_basis,
                    m.load_unit_code AS source_pallet_type_code,
                    m.load_unit_name AS source_pallet_type_name,
                    m.load_unit_code AS source_loading_equipment_code,
                    m.load_unit_name AS source_loading_equipment_name,
                    m.height_cm AS source_pallet_height_cm,
                    m.weight_from_kg AS source_max_weight_from_kg,
                    m.weight_to_kg AS source_max_weight_to_kg,
                    m.weight_to_kg AS source_max_weight_kg
                FROM offer_freight_matrices m
                JOIN offer_freight_matrix_rows r ON r.offer_matrix_id=m.id
                JOIN offer_freight_matrix_cells c ON c.offer_matrix_id=m.id AND c.offer_matrix_row_id=r.id
                WHERE m.id=:matrix_id
                ORDER BY c.zone_no, r.sort_order, r.id');
            $stmt->execute([':matrix_id'=>$matrixId]);
            $rows = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $sourceSetId = (int)($row['source_tariff_set_id'] ?? 0);
                $sourceZoneId = (int)($row['source_zone_id'] ?? 0);
                $zoneNumber = (int)(($row['source_zone_number'] ?? 0) ?: ($row['zone_no'] ?? 0));
                $zoneName = trim((string)(($row['customer_zone_label'] ?? '') ?: ($row['source_zone_name'] ?? '')));
                if ($zoneName === '' && $zoneNumber > 0) { $zoneName = 'Zone '.$zoneNumber; }
                $customerRowLabel = trim((string)($row['customer_row_label'] ?? ''));
                $offerMatrixRowId = (int)($row['offer_matrix_row_id'] ?? 0);
                $sourcePriceRowId = (int)($row['source_price_row_id'] ?? 0);
                $rows[] = [
                    'id' => (int)($row['source_offer_line_id'] ?? 0),
                    'offer_id' => $offerId,
                    'block_instance_id' => $blockInstanceId ?: (int)($row['block_instance_id'] ?? 0),
                    'tariff_set_id' => $sourceSetId,
                    'zone_id' => $sourceZoneId,
                    'price_row_id' => $sourcePriceRowId > 0 ? $sourcePriceRowId : $offerMatrixRowId,
                    'pallet_count' => (int)($row['customer_pallet_count'] ?? 0),
                    'tariff_name' => trim((string)(($row['name'] ?? '') ?: ($row['source_tariff_name'] ?? 'Frachtkosten'))),
                    'country_code' => trim((string)(($row['source_country_code'] ?? '') ?: ($row['origin_label'] ?? ''))),
                    'country_scope' => trim((string)(($row['destination_label'] ?? '') ?: ($row['source_country_scope'] ?? ''))),
                    'bulkiness_rules_json' => (string)($row['bulkiness_rules_json'] ?? ''),
                    'parcel_country_layout' => (string)($row['parcel_country_layout'] ?? ''),
                    'tariff_basis' => trim((string)(($row['price_basis'] ?? '') ?: ($row['source_tariff_basis'] ?? 'PAL'))),
                    'pallet_type_code' => trim((string)(($row['load_unit_code'] ?? '') ?: ($row['source_pallet_type_code'] ?? ''))),
                    'pallet_type_name' => trim((string)(($row['load_unit_name'] ?? '') ?: ($row['source_pallet_type_name'] ?? ''))),
                    'loading_equipment_code' => trim((string)($row['source_loading_equipment_code'] ?? '')),
                    'loading_equipment_name' => trim((string)($row['source_loading_equipment_name'] ?? '')),
                    'pallet_height_cm' => trim((string)(($row['height_cm'] ?? '') ?: ($row['source_pallet_height_cm'] ?? ''))),
                    'max_weight_from_kg' => trim((string)(($row['weight_from_kg'] ?? '') ?: ($row['source_max_weight_from_kg'] ?? ''))),
                    'max_weight_to_kg' => trim((string)(($row['weight_to_kg'] ?? '') ?: ($row['source_max_weight_to_kg'] ?? ''))),
                    'max_weight_kg' => trim((string)($row['source_max_weight_kg'] ?? '')),
                    'zone_name' => $zoneName,
                    'zone_number' => $zoneNumber,
                    'zone_description' => (string)($row['source_zone_description'] ?? ''),
                    'zone_sort_order' => (int)(($row['source_zone_sort_order'] ?? 0) ?: ($row['zone_no'] ?? 100)),
                    'row_label' => $customerRowLabel,
                    'customer_matrix_row_label' => $customerRowLabel,
                    // Fix 12.11.2026: the „Hinweis“ column also on this main path (offer snapshot), not only via applyOfferMatrixRowLabels().
                    'matrix_row_hint' => FreightMatrixRowHint::clean((string)($row['customer_row_hint'] ?? '')),
                    'from_text' => $customerRowLabel,
                    'row_sort_order' => (int)($row['customer_row_sort_order'] ?? 100),
                    'route_label' => trim((string)(($row['name'] ?? '') ?: 'Frachtkosten')),
                    'net_price' => (float)($row['price'] ?? 0),
                    'quantity' => 1.0,
                    'net_total' => (float)($row['price'] ?? 0),
                    'currency' => (string)(($row['cell_currency'] ?? '') ?: ($row['currency'] ?? 'EUR')),
                    'sort_order' => ((int)(($row['source_zone_sort_order'] ?? 0) ?: ($row['zone_no'] ?? 100)) * 1000) + (int)($row['customer_row_sort_order'] ?? 100),
                ];
            }
            return $rows;
        } catch (Throwable $e) {
            error_log('freight pdf customer matrix rows failed: '.$e->getMessage());
            return [];
        }
    }

    public static function applyOfferMatrixRowLabels(PDO $pdo, int $offerId, int $blockInstanceId, int $tariffSetId, array $freightRows): array {
        if ($offerId <= 0 || !$freightRows) { return $freightRows; }
        try {
            if (!is_callable('App\\Core\\DatabaseSchema::cachedTableExists') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices') || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrix_rows')) {
                return $freightRows;
            }
            $matrix = null;
            if ($blockInstanceId > 0) {
                $stmt = $pdo->prepare('SELECT * FROM offer_freight_matrices WHERE offer_id=:offer_id AND block_instance_id=:block_instance_id ORDER BY updated_at DESC, id DESC LIMIT 1');
                $stmt->execute([':offer_id'=>$offerId, ':block_instance_id'=>$blockInstanceId]);
                $matrixData = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $matrix = (int)($matrixData['id'] ?? 0);
            }
            if ($matrix <= 0 && $tariffSetId > 0) {
                $stmt = $pdo->prepare('SELECT * FROM offer_freight_matrices WHERE offer_id=:offer_id AND source_tariff_set_id=:set_id AND (block_instance_id IS NULL OR block_instance_id=0 OR block_instance_id=:block_instance_id) ORDER BY block_instance_id DESC, updated_at DESC, id DESC LIMIT 1');
                $stmt->execute([':offer_id'=>$offerId, ':set_id'=>$tariffSetId, ':block_instance_id'=>$blockInstanceId]);
                $matrixData = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $matrix = (int)($matrixData['id'] ?? 0);
            }
            if ($matrix <= 0) { return $freightRows; }

            // Legacy offers can have saved matrix metadata without snapshot cells.
            // Keep their saved freight prices and carry the same matrix's notes/type into the PDF.
            $isPalletToll = FreightMatrixPalletToll::isMatrix($matrixData);
            foreach ($freightRows as &$line) {
                $lineSetId = (int)($line['tariff_set_id'] ?? 0);
                if ($lineSetId <= 0 || $lineSetId === (int)($matrixData['source_tariff_set_id'] ?? 0)) {
                    $line['bulkiness_rules_json'] = (string)($matrixData['bulkiness_rules_json'] ?? '');
                    if ($isPalletToll) {
                        $line['tariff_basis'] = FreightMatrixPalletToll::BASIS;
                        $line['parcel_country_layout'] = (string)($matrixData['parcel_country_layout'] ?? '');
                    }
                }
            }
            unset($line);

            // Nutzerauftrag 09.11.2026: row hints come only from the offer snapshot, never live from the master matrix.
            $withHints = FreightMatrixRowHint::snapshotReady($pdo);
            $rowStmt = $pdo->prepare('SELECT source_price_row_id,row_label,pallet_count,sort_order'.($withHints ? ',hint_text' : '').' FROM offer_freight_matrix_rows WHERE offer_matrix_id=:matrix_id ORDER BY sort_order,id');
            $rowStmt->execute([':matrix_id'=>$matrix]);
            $bySource = [];
            $byPallet = [];
            $hintBySource = [];
            foreach ($rowStmt->fetchAll() ?: [] as $row) {
                $hint = trim((string)($row['hint_text'] ?? ''));
                if ($hint !== '' && (int)($row['source_price_row_id'] ?? 0) > 0) { $hintBySource[(int)$row['source_price_row_id']] = $hint; }
                $label = trim((string)($row['row_label'] ?? ''));
                if ($label === '') { continue; }
                $sourceId = (int)($row['source_price_row_id'] ?? 0);
                if ($sourceId > 0) { $bySource[$sourceId] = $label; }
                $palletCount = (int)($row['pallet_count'] ?? 0);
                if ($palletCount > 0 && !isset($byPallet[$palletCount])) { $byPallet[$palletCount] = $label; }
            }
            if (!$bySource && !$byPallet) { return $freightRows; }

            foreach ($freightRows as &$line) {
                $sourceId = (int)($line['price_row_id'] ?? 0);
                $palletCount = (int)($line['pallet_count'] ?? 0);
                $label = $sourceId > 0 ? ($bySource[$sourceId] ?? '') : '';
                if ($label === '' && $palletCount > 0) { $label = $byPallet[$palletCount] ?? ''; }
                if ($label !== '') {
                    $line['customer_matrix_row_label'] = $label;
                    $line['row_label'] = $label;
                }
                if ($sourceId > 0 && isset($hintBySource[$sourceId])) { $line['matrix_row_hint'] = $hintBySource[$sourceId]; }
            }
            unset($line);
        } catch (Throwable $e) {
            error_log('freight pdf offer matrix row labels failed: '.$e->getMessage());
        }
        return $freightRows;
    }

    public static function applySystemMatrixLabels(PDO $pdo, array $freightRows, ?callable $authorize = null): array {
        if (!$freightRows) { return $freightRows; }
        try {
            $rowIds = [];
            $zoneIds = [];
            foreach ($freightRows as $line) {
                $rowId = (int)($line['price_row_id'] ?? 0);
                $zoneId = (int)($line['zone_id'] ?? 0);
                if ($rowId > 0) { $rowIds[] = $rowId; }
                if ($zoneId > 0) { $zoneIds[] = $zoneId; }
            }
            $rowIds = array_values(array_unique($rowIds));
            $zoneIds = array_values(array_unique($zoneIds));
            $systemRows = [];
            $systemZones = [];

            if ($rowIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_price_rows')) {
                $stmt = $pdo->query('SELECT id,tariff_set_id,row_label,pallet_count,sort_order FROM freight_tariff_price_rows WHERE id IN ('.implode(',', $rowIds).')');
                foreach (($stmt ? $stmt->fetchAll() : []) as $row) {
                    $systemRows[(int)$row['id']] = $row;
                }
            }
            if ($zoneIds && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_zones')) {
                $stmt = $pdo->query('SELECT id,tariff_set_id,zone_name,zone_number,description,sort_order FROM freight_tariff_zones WHERE id IN ('.implode(',', $zoneIds).')');
                foreach (($stmt ? $stmt->fetchAll() : []) as $zone) {
                    $systemZones[(int)$zone['id']] = $zone;
                }
            }

            foreach ($freightRows as &$line) {
                if (($line['tariff_basis'] ?? '') === FreightMatrixCountryParcelStorage::BASIS) { continue; }
                $tariffSetId = (int)($line['tariff_set_id'] ?? 0);
                $rowId = (int)($line['price_row_id'] ?? 0);
                $systemRow = $systemRows[$rowId] ?? null;
                if ($systemRow && ($tariffSetId <= 0 || (int)$systemRow['tariff_set_id'] === $tariffSetId)) {
                    if ($authorize !== null) { $authorize('tariff', (int)$systemRow['tariff_set_id']); }
                    $label = trim((string)($systemRow['row_label'] ?? ''));
                    if ($label !== '') {
                        // Keep the offer-owned quantity prefix when applying catalog labels.
                        $label = OfferFreightRowLabelService::display($label, (string)(($line['customer_matrix_row_label'] ?? '') ?: ($line['from_text'] ?? '')));
                        $line['row_label'] = $label;
                        $line['customer_matrix_row_label'] = $label;
                        $line['from_text'] = $label;
                    }
                    $line['pallet_count'] = (int)($systemRow['pallet_count'] ?? $line['pallet_count'] ?? 0);
                    $line['row_sort_order'] = (int)($systemRow['sort_order'] ?? $line['row_sort_order'] ?? 0);
                }

                $zoneId = (int)($line['zone_id'] ?? 0);
                $systemZone = $systemZones[$zoneId] ?? null;
                if ($systemZone && ($tariffSetId <= 0 || (int)$systemZone['tariff_set_id'] === $tariffSetId)) {
                    if ($authorize !== null) { $authorize('tariff', (int)$systemZone['tariff_set_id']); }
                    $zoneLabel = trim((string)($systemZone['zone_name'] ?? ''));
                    if ($zoneLabel !== '') { $line['zone_name'] = $zoneLabel; }
                    $line['zone_number'] = (int)($systemZone['zone_number'] ?? $line['zone_number'] ?? 0);
                    $line['zone_description'] = (string)($systemZone['description'] ?? '');
                    $line['zone_sort_order'] = (int)($systemZone['sort_order'] ?? $line['zone_sort_order'] ?? 0);
                }
            }
            unset($line);
        } catch (Throwable $e) {
            if ($authorize !== null) { throw $e; }
            error_log('freight pdf system matrix labels failed: '.$e->getMessage());
        }
        return $freightRows;
    }

    public static function matrixGroups(array $freightRows, ?int $blockInstanceId = null, ?PDO $pdo = null, ?callable $authorize = null): array {
        $groups = [];
        foreach ($freightRows as $line) {
            if ($blockInstanceId !== null) {
                $lineBlockInstanceId = (int)($line['block_instance_id'] ?? 0);
                // v227: Historische Frachtkostenpositionen konnten block_instance_id = NULL haben.
                // Die Adminseite zeigt diese globalen Positionen bei geöffnetem Baustein bereits an,
                // der PDF-Renderer hatte sie aber herausgefiltert. Dadurch blieb die Frachtmatrix im PDF leer.
                // Regel: Positionen mit konkreter block_instance_id nur beim passenden Baustein zeigen;
                // globale/null Positionen beim Frachtbaustein als Fallback mit anzeigen.
                if ($lineBlockInstanceId > 0 && $lineBlockInstanceId !== $blockInstanceId) {
                    continue;
                }
            }
            $setId = (int)($line['tariff_set_id'] ?? 0);
            $key = ($setId > 0 ? 'set_'.$setId : 'block_'.(int)($line['block_instance_id'] ?? 0));
            if (!isset($groups[$key])) {
                $from = trim((string)($line['max_weight_from_kg'] ?? ''));
                $to = trim((string)(($line['max_weight_to_kg'] ?? '') ?: ($line['max_weight_kg'] ?? '')));
                $weight = '';
                if ($from !== '' || $to !== '') {
                    $weight = trim(($from !== '' ? rtrim(rtrim($from, '0'), '.') : '0') . '–' . ($to !== '' ? rtrim(rtrim($to, '0'), '.') : '') . ' kg');
                }
                $groups[$key] = [
                    'title' => (string)(($line['tariff_name'] ?? '') ?: ($line['route_label'] ?? 'Frachtkosten')),
                    'country' => trim((string)($line['country_code'] ?? '')),
                    'country_scope' => trim((string)($line['country_scope'] ?? '')),
                    'tariff_basis' => FreightMatrixPalletToll::isMatrix($line) ? FreightMatrixPalletToll::BASIS : strtoupper(trim((string)($line['tariff_basis'] ?? 'PAL'))),
                    'pallet_code' => trim((string)(($line['pallet_type_code'] ?? '') ?: ($line['loading_equipment_code'] ?? ''))),
                    'pallet' => trim((string)(($line['pallet_type_name'] ?? '') ?: (($line['loading_equipment_name'] ?? '') ?: (($line['pallet_type_code'] ?? '') ?: ($line['loading_equipment_code'] ?? ''))))),
                    'pallet_height' => \App\Services\FreightMatrixFormatService::palletHeightLabel($line['pallet_height_cm'] ?? ''),
                    'stackable' => '',
                    'weight' => $weight,
                    'tariff_set_id' => $setId,
                    'offer_id' => (int)($line['offer_id'] ?? 0),
                    'block_instance_id' => (int)($line['block_instance_id'] ?? 0),
                    'bulkiness_rules_json' => (string)($line['bulkiness_rules_json'] ?? ''),
                    'parcel_country_layout' => (string)($line['parcel_country_layout'] ?? ''),
                    'zones' => [],
                    'rows' => [],
                    'cells' => [],
                ];
            }
            $zoneId = (int)($line['zone_id'] ?? 0);
            $zoneNumber = (int)($line['zone_number'] ?? 0);
            $zoneName = trim((string)($line['zone_name'] ?? ''));
            $zoneKey = $zoneId > 0 ? (string)$zoneId : ($zoneNumber > 0 ? 'zone_'.$zoneNumber : ('zone_'.md5($zoneName !== '' ? $zoneName : 'unknown')));
            $rowId = (int)($line['price_row_id'] ?? 0);
            if ($zoneId > 0 || $zoneName !== '' || $zoneNumber > 0) {
                $groups[$key]['zones'][$zoneKey] = [
                    'id' => $zoneId,
                    'zone_key' => $zoneKey,
                    'label' => $zoneName !== '' ? $zoneName : ($zoneNumber > 0 ? ('Zone '.$zoneNumber) : ('Zone '.$zoneId)),
                    'description' => (string)($line['zone_description'] ?? ''),
                    'zone_number' => $zoneNumber,
                    'zone_name' => $zoneName,
                    'tariff_set_id' => $setId,
                    'sort' => (int)($line['zone_sort_order'] ?? $zoneNumber ?? $zoneId ?? 100),
                ];
            }
            if ($rowId > 0) {
                $customerRowLabel = trim((string)(($line['customer_matrix_row_label'] ?? '') ?: ($line['from_text'] ?? '')));
                $rawRowLabel = (string)($customerRowLabel !== ''
                    ? $customerRowLabel
                    : (($line['row_label'] ?? '') ?: ((int)($line['pallet_count'] ?? 0).' PAL')));
                $cleanRowLabel = $customerRowLabel !== ''
                    ? $customerRowLabel
                    : self::cleanRowLabel($rawRowLabel, $line['pallet_count'] ?? null, (string)($groups[$key]['tariff_basis'] ?? ''));
                $rowMode = self::rowMode($rawRowLabel);
                $groups[$key]['rows'][$rowId] = [
                    'id' => $rowId,
                    'label' => $cleanRowLabel,
                    'raw_label' => $rawRowLabel,
                    'mode' => $rowMode,
                    'mode_label' => self::modeLabel($rowMode, $cleanRowLabel),
                    'pallet_count' => (int)($line['pallet_count'] ?? 0),
                    'sort' => (int)($line['row_sort_order'] ?? $line['pallet_count'] ?? 100),
                    'hint' => trim((string)($line['matrix_row_hint'] ?? ($groups[$key]['rows'][$rowId]['hint'] ?? ''))),
                ];
                if ($groups[$key]['rows'][$rowId]['hint'] !== '') { $groups[$key]['has_hints'] = true; }
            }
            if (($zoneId > 0 || $zoneName !== '' || $zoneNumber > 0) && $rowId > 0) {
                $groups[$key]['cells'][$rowId][$zoneKey] = [
                    'price' => (float)($line['net_price'] ?? 0),
                    'currency' => (string)($line['currency'] ?? 'EUR'),
                ];
            }
        }
        $allZoneIds = [];
        $resolvedZoneIdsByKey = [];
        foreach ($groups as $groupKey => $g) {
            foreach ($g['zones'] as $zoneKey => $zone) {
                $zoneId = (int)($zone['id'] ?? 0);
                if ($zoneId > 0) {
                    $allZoneIds[] = $zoneId;
                    $resolvedZoneIdsByKey[$groupKey.'::'.$zoneKey] = $zoneId;
                    continue;
                }
                $zoneNumber = (int)($zone['zone_number'] ?? 0);
                $zoneName = trim((string)($zone['zone_name'] ?? ''));
                $tariffSetId = (int)($zone['tariff_set_id'] ?? $g['tariff_set_id'] ?? 0);
                if ($tariffSetId <= 0 || ($zoneNumber <= 0 && $zoneName === '')) {
                    continue;
                }
                try {
                    $pdo ??= Database::pdo();
                    if ($authorize !== null) { $authorize('tariff', $tariffSetId); }
                    if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_zones')) {
                        $stmt = null;
                        if ($zoneNumber > 0) {
                            $stmt = $pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=:tariff_set_id AND zone_number=:zone_number ORDER BY id DESC LIMIT 1');
                            $stmt->execute([':tariff_set_id'=>$tariffSetId, ':zone_number'=>$zoneNumber]);
                        } elseif ($zoneName !== '') {
                            $stmt = $pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=:tariff_set_id AND (zone_name=:zone_name OR zone_name=:zone_name_alt OR REPLACE(zone_name, "Zone ", "")=:zone_name_plain) ORDER BY id DESC LIMIT 1');
                            $stmt->execute([':tariff_set_id'=>$tariffSetId, ':zone_name'=>$zoneName, ':zone_name_alt'=>'Zone '.$zoneName, ':zone_name_plain'=>preg_replace('/^zone\s+/iu', '', $zoneName)]);
                        }
                        if ($stmt) {
                            $resolvedId = (int)($stmt->fetchColumn() ?: 0);
                            if ($resolvedId > 0) {
                                $allZoneIds[] = $resolvedId;
                                $resolvedZoneIdsByKey[$groupKey.'::'.$zoneKey] = $resolvedId;
                            }
                        }
                    }
                } catch (Throwable $error) { if ($authorize !== null) { throw $error; } }
            }
        }
        $plzMap = [];
        if ($allZoneIds) {
            try {
                $plzMap = \App\Services\FreightZoneLabelService::forZones($pdo ?? Database::pdo(), $allZoneIds, $authorize);
            } catch (Throwable $error) {
                if ($authorize !== null) { throw $error; }
                // Wie bisher bleiben Matrixdaten auch bei fehlender PLZ-Verbindung nutzbar.
            }
        }
        foreach ($groups as $groupKey => &$g) {
            foreach ($g['zones'] as $zoneKey => &$zone) {
                $resolvedZoneId = (int)($resolvedZoneIdsByKey[$groupKey.'::'.$zoneKey] ?? 0);
                $zone['plz'] = $resolvedZoneId > 0 ? ($plzMap[$resolvedZoneId] ?? '') : '';
            }
            unset($zone);
            uasort($g['zones'], fn($a,$b) => ($a['sort'] <=> $b['sort']) ?: strcmp($a['label'], $b['label']));
            uasort($g['rows'], function($a,$b){ return \App\Services\FreightMatrixCatalogService::compareRows(['id'=>$a['id'] ?? 0, 'row_label'=>OfferFreightRowLabelService::baseLabel((string)($a['label'] ?? '')), 'sort_order'=>$a['sort'] ?? 0], ['id'=>$b['id'] ?? 0, 'row_label'=>OfferFreightRowLabelService::baseLabel((string)($b['label'] ?? '')), 'sort_order'=>$b['sort'] ?? 0]); });
        }
        unset($g);
        return $groups;
    }

    public static function firstColumnLabel(array $group, array $blockData = []): string {
        $tariffBasis = strtoupper(trim((string)($group['tariff_basis'] ?? 'PAL')));
        $fixedLabel = match ($tariffBasis) {
            'LDM' => 'Lademeter',
            'KG' => 'Gewicht',
            'SHIPMENT' => 'Sendung',
            'PARCEL_COUNTRIES' => 'Land',
            'IBC_DESTINATIONS' => 'IBC',
            default => '',
        };
        if ($fixedLabel !== '') { return $fixedLabel; }

        $loadingUnitCode = trim((string)(($blockData['freight_matrix_basis_pallet_type_code'] ?? '') ?: ($group['pallet_code'] ?? '')));
        $loadingUnit = [
            'pallet_type_code' => $loadingUnitCode,
            'pallet_type_name' => trim((string)(($blockData['freight_matrix_basis_pallet_type_name'] ?? '') ?: ($group['pallet'] ?? ''))),
        ];
        if ($loadingUnitCode !== '') {
            try {
                $shortLabel = trim(\App\Services\FreightMatrixCatalogService::loadingUnitShortLabel(Database::pdo(), $loadingUnit));
                if ($shortLabel !== '' && strtolower($shortLabel) !== 'default') { return $shortLabel; }
            } catch (Throwable) {}
        }
        return 'Paletten';
    }

    /** @return array{groups: array, block_data: array} */
    public static function prepare(array $freightRows, ?int $blockInstanceId = null, array $blockData = [], int $offerId = 0): array {
        // Prices and basis data remain offer-owned; system reads update labels only.
        $pdo = Database::pdo();
        $freightRows = self::applySystemMatrixLabels($pdo, $freightRows);
        $groups = self::matrixGroups($freightRows, $blockInstanceId);
        if ($offerId > 0 && $blockInstanceId !== null && $blockInstanceId > 0) {
            $blockData = self::offerBasisData($pdo, $offerId, $blockInstanceId, $blockData);
        }
        foreach ($groups as &$group) {
            $group['first_column_label'] = self::firstColumnLabel($group, $blockData);
            if (($group['tariff_basis'] ?? '') === FreightMatrixCountryParcelStorage::BASIS) {
                $layout=(string)($group['parcel_country_layout'] ?? '');
                if ($layout === '') {
                    $owner=$offerId ?: (int)$group['offer_id'];
                    $block=$blockInstanceId ?? (int)$group['block_instance_id'];
                    $saved=$pdo->prepare('SELECT parcel_country_layout FROM offer_freight_matrices WHERE offer_id=:offer AND source_tariff_set_id=:set AND '.($block ? 'block_instance_id=:block' : 'block_instance_id IS NULL').' ORDER BY id DESC LIMIT 1');
                    $params=[':offer'=>$owner,':set'=>$group['tariff_set_id']];
                    if ($block) $params[':block']=$block;
                    $saved->execute($params); $layout=(string)($saved->fetchColumn() ?: '');
                }
                $group=ParcelCountryMatrixPresentation::apply($group,$layout);
            }

        }
        unset($group);
        return ['groups'=>$groups, 'block_data'=>$blockData];
    }
}
