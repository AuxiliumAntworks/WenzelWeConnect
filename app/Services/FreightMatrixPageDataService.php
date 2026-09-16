<?php
namespace App\Services;
use PDO;
use Throwable;

final class FreightMatrixPageDataService
{
    public static function prices(PDO $pdo, int $setId): array {
    $rowsStmt = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY sort_order, pallet_count');
    $rowsStmt->execute([':id'=>$setId]); $rows=$rowsStmt->fetchAll();

    $pricesStmt = $pdo->prepare('SELECT * FROM freight_tariff_prices WHERE tariff_set_id=:id');
    $pricesStmt->execute([':id'=>$setId]); $priceMap=[];
    foreach($pricesStmt->fetchAll() as $pr) $priceMap[$pr['price_row_id'].'_'.$pr['zone_id']] = $pr;

        return compact('rows','priceMap');
    }
    public static function zoneModels(PDO $pdo): array {
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models')) { return []; }
        $result = [];
        foreach ($pdo->query('SELECT id,country_code,name,sender_location_label FROM freight_zone_models WHERE is_active=1 ORDER BY sort_order,name,id')->fetchAll() as $row) { $result[strtoupper((string)$row['country_code'])][] = $row; }
        return $result;
    }
    public static function activeMatrices(PDO $pdo): array {
            $matrixOptions = $pdo->query('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.is_active=1 ORDER BY s.country_code, zm.sort_order, zm.name, s.pallet_type_code, s.max_weight_from_kg, s.max_weight_to_kg, s.name')->fetchAll();
        return $matrixOptions;
    }
}
