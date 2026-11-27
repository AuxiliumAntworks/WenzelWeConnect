<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseSchema;
use PDO;

/** Catalog eligibility only. Saved offer copies deliberately keep their conditions. */
final class OfferServicePieceGoodsScope
{
    public static function options(): array
    {
        return ['standard'=>'Stückgut ohne Paket', 'parcel'=>'Nur Paket', 'both'=>'Stückgut einschließlich Paket'];
    }

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::cachedHasColumn($pdo, 'offer_service_options', 'piece_goods_scope');
    }

    public static function normalize(mixed $value): string
    {
        return is_string($value) && isset(self::options()[$value]) ? $value : 'standard';
    }

    public static function matches(array $service, array $areas): bool
    {
        // Normalized offer snapshots have no catalog-only scope. Do not reinterpret them.
        if (!array_key_exists('piece_goods_scope', $service)
            || !OfferServiceOptionsService::isAdditionalType($service)) return true;
        $scope = self::normalize($service['piece_goods_scope']);
        return $scope === 'both' || in_array($scope, $areas, true);
    }

    public static function areasForChild(int $offerId, int $childId): array
    {
        if ($offerId <= 0 || $childId <= 0) return ['standard'];
        $blocks = OfferLogisticsContextService::blocksForOffer($offerId);
        $parent = OfferLogisticsContextService::parentForChild($blocks, $childId);
        $candidates = $parent ? (OfferLogisticsContextService::groupSections($blocks, $parent)['freight'] ?? []) : $blocks;
        $pdo = Database::pdo();
        $areas = [];
        foreach ($candidates as $block) {
            if (!OfferBlockEditorRegistry::isFreightMatrix($block)) continue;
            // An ungrouped child must not inherit a different explicit group's matrix.
            if (!$parent && (int)($block['service_group_id'] ?? $block['structure_parent_id'] ?? 0) > 0) continue;
            $data = OfferBlockDataService::effectiveInstanceData($block);
            $raw = json_decode((string)($block['data_json'] ?? ''), true);
            if (is_array($raw)) $data = $raw + $data;
            $setId = (int)($data['freight_tariff_set_id'] ?? 0);
            $activeSets = [];
            if (DatabaseSchema::cachedTableExists($pdo, 'offer_freight_tariff_lines')) {
                $lines = $pdo->prepare('SELECT DISTINCT tariff_set_id FROM offer_freight_tariff_lines WHERE offer_id=? AND block_instance_id=?');
                $lines->execute([$offerId, (int)$block['id']]);
                $activeSets = array_map('intval', $lines->fetchAll(PDO::FETCH_COLUMN));
            }
            if (!$activeSets && $setId > 0) $activeSets = [$setId];
            $matrices = [];
            if (DatabaseSchema::cachedTableExists($pdo, 'offer_freight_matrices')) {
                $stmt = $pdo->prepare('SELECT * FROM offer_freight_matrices WHERE offer_id=? AND block_instance_id=?');
                $stmt->execute([$offerId, (int)$block['id']]);
                $matrices = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if ($activeSets) $matrices = array_values(array_filter($matrices,
                    static fn(array $matrix): bool => in_array((int)($matrix['source_tariff_set_id'] ?? 0), $activeSets, true)));
            }
            if ($matrices) {
                foreach ($matrices as $matrix) $areas[self::isParcel($pdo, $matrix) ? 'parcel' : 'standard'] = true;
                continue;
            }
            $set = [];
            if ($setId > 0 && DatabaseSchema::cachedTableExists($pdo, 'freight_tariff_sets')) {
                $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=?');
                $stmt->execute([$setId]);
                $set = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }
            if (!$set) {
                $set = ['load_unit_code'=>$data['freight_matrix_assistant_load_unit_code'] ?? $data['freight_matrix_basis_pallet_type_code'] ?? '',
                    'zone_model_id'=>$data['freight_matrix_basis_zone_model_id'] ?? 0];
            }
            $areas[self::isParcel($pdo, $set) ? 'parcel' : 'standard'] = true;
        }
        return $areas ? array_keys($areas) : ['standard'];
    }

    private static function isParcel(PDO $pdo, array $matrix): bool
    {
        if (($matrix['price_basis'] ?? $matrix['tariff_basis'] ?? '') === 'PARCEL_COUNTRIES') return true;
        foreach (['load_unit_code', 'pallet_type_code', 'loading_equipment_code'] as $key) {
            if (strtoupper(trim((string)($matrix[$key] ?? ''))) === 'PK') return true;
        }
        // Nutzerauftrag 23.11.2026: Paketversand steht als Kopie an der angebotseigenen Matrix; das zentrale
        // Zonenmodell gilt nur noch für Altbestand ohne Eigentum.
        if (FreightMatrixOwnership::ready($pdo)) {
            $set = $matrix;
            $setId = (int)($matrix['source_tariff_set_id'] ?? 0);
            if (!array_key_exists('owner_offer_id', $set) && $setId > 0) {
                $stmt = $pdo->prepare('SELECT owner_offer_id, is_parcel_shipping FROM freight_tariff_sets WHERE id=?');
                $stmt->execute([$setId]);
                $set = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }
            if (($set['owner_offer_id'] ?? null) !== null) return (int)($set['is_parcel_shipping'] ?? 0) === 1;
        }
        $zone = (int)($matrix['zone_model_id'] ?? 0);
        if ($zone > 0 && DatabaseSchema::cachedHasColumn($pdo, 'freight_zone_models', 'is_parcel_shipping')) {
            $stmt = $pdo->prepare('SELECT is_parcel_shipping FROM freight_zone_models WHERE id=?');
            $stmt->execute([$zone]);
            return (int)$stmt->fetchColumn() === 1;
        }
        return false;
    }
}
