<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Nutzerauftrag 09.11.2026: read-only overview of the global zone model behind an offer freight matrix,
 * shown to active global sysadmins under "Weitere Einstellungen" with a link to the zone model settings.
 * Never writes; stored tariff and offer data stay untouched.
 */
final class OfferFreightZoneModelOverview
{
    public const SETTINGS_PATH = '/system/settings/zone-models';
    private const MAX_ROWS = 5000;

    /** Same precedence as the matrix basis on the freight page: stored block value before the tariff set. */
    public static function zoneModelId(array $blockData, ?array $selectedSet): int
    {
        if (array_key_exists('freight_matrix_basis_zone_model_id', $blockData)) {
            return max(0, (int)$blockData['freight_matrix_basis_zone_model_id']);
        }
        return max(0, (int)($selectedSet['zone_model_id'] ?? 0));
    }

    /**
     * @return array{model: ?array, zones: list<array{number:int,name:string,ranges:list<string>}>, truncated: bool, settings_url: ?string}
     */
    public static function load(PDO $pdo, int $zoneModelId, bool $linkAllowed): array
    {
        $result = ['model' => null, 'zones' => [], 'truncated' => false, 'settings_url' => $linkAllowed ? self::SETTINGS_PATH : null];
        if ($zoneModelId <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models')) {
            return $result;
        }
        $model = $pdo->prepare('SELECT id,country_code,name,sender_location_label,is_active FROM freight_zone_models WHERE id=:id');
        $model->execute([':id' => $zoneModelId]);
        $row = $model->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return $result;
        }
        $result['model'] = [
            'id' => (int)$row['id'],
            'name' => (string)$row['name'],
            'country_code' => (string)$row['country_code'],
            'sender' => trim((string)($row['sender_location_label'] ?? '')),
            'active' => (int)$row['is_active'] === 1,
        ];
        if ($linkAllowed) {
            $result['settings_url'] = self::SETTINGS_PATH.'?edit='.(int)$row['id'];
        }
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_zones')
            || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_model_plz_ranges')) {
            return $result;
        }
        $stmt = $pdo->prepare('SELECT z.id,z.zone_number,z.zone_name,r.plz_from,r.plz_to,r.label
            FROM freight_zone_model_zones z
            LEFT JOIN freight_zone_model_plz_ranges r ON r.zone_id=z.id
            WHERE z.zone_model_id=:id
            ORDER BY z.sort_order,z.zone_number,z.id,r.sort_order,r.plz_from,r.plz_to,r.id
            LIMIT '.(self::MAX_ROWS + 1));
        $stmt->execute([':id' => $zoneModelId]);
        $zones = [];
        $count = 0;
        while (($r = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            if (++$count > self::MAX_ROWS) { $result['truncated'] = true; break; }
            $id = (int)$r['id'];
            if (!isset($zones[$id])) {
                $zones[$id] = ['number' => (int)$r['zone_number'], 'name' => (string)$r['zone_name'], 'ranges' => []];
            }
            if ($r['plz_from'] !== null || $r['plz_to'] !== null || $r['label'] !== null) {
                $label = FreightZoneLabelService::normalizeRangeLabel($r['label'], $r['plz_from'], $r['plz_to'])['label'];
                if ($label !== '' && !in_array($label, $zones[$id]['ranges'], true)) {
                    $zones[$id]['ranges'][] = $label;
                }
            }
        }
        $result['zones'] = array_values($zones);
        return $result;
    }
}
