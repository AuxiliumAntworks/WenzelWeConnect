<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;
use Throwable;

/** Reuses the typed grid contract without creating geographic zones or storing totals twice. */
final class FreightMatrixPalletTollStorage
{
    public static function import(PDO $pdo, int $setId, array $validation, bool $replace): array
    {
        if (empty($validation['ok']) || ($validation['schema'] ?? '') !== FreightMatrixPalletToll::SCHEMA) throw new RuntimeException('Ungültige Fracht-/Mautmatrix.');
        if (!DatabaseSchema::hasColumn($pdo, 'freight_tariff_sets', 'parcel_country_layout') || !DatabaseSchema::hasColumn($pdo, 'offer_freight_matrices', 'parcel_country_layout')) throw new RuntimeException('Das Matrix-Metadatenschema (Migration 405) muss bereitstehen.');
        $owns = !$pdo->inTransaction();
        if ($owns) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT pallet_toll_import');
        try {
            $read = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=? FOR UPDATE'); $read->execute([$setId]); $set = $read->fetch();
            if (!$set) throw new RuntimeException('Matrix wurde nicht gefunden.');
            $read = $pdo->prepare('SELECT * FROM freight_tariff_zones WHERE tariff_set_id=? ORDER BY zone_number'); $read->execute([$setId]); $columns = $read->fetchAll();
            $read = $pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=? ORDER BY sort_order,id'); $read->execute([$setId]); $oldRows = $read->fetchAll();
            if (($columns || $oldRows) && !FreightMatrixPalletToll::isMatrix($set)) throw new RuntimeException('Für Fracht und Maut bitte eine neue Matrix verwenden. Bestehende Zonenmatrizen bleiben unverändert.');
            if ($columns && (array_column($columns, 'zone_name', 'zone_number') != FreightMatrixPalletToll::COLUMNS)) throw new RuntimeException('Die gespeicherten Fracht-/Mautspalten sind nicht eindeutig.');
            $columnIds = array_map('intval', array_column($columns, 'id', 'zone_number'));
            if (!$columns) {
                $insert = $pdo->prepare('INSERT INTO freight_tariff_zones(tariff_set_id,zone_number,zone_name,sort_order,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW())');
                foreach (FreightMatrixPalletToll::COLUMNS as $number => $label) {
                    $insert->execute([$setId,$number,$label,$number*10]); $columnIds[$number] = (int)$pdo->lastInsertId();
                }
            }
            if ($replace) {
                $pdo->prepare('DELETE FROM freight_tariff_prices WHERE tariff_set_id=?')->execute([$setId]);
                $pdo->prepare('DELETE FROM freight_tariff_price_rows WHERE tariff_set_id=?')->execute([$setId]); $oldRows = [];
            }
            $byQuantity = [];
            foreach ($oldRows as $row) {
                $quantity = (int)$row['pallet_count'];
                if (isset($byQuantity[$quantity])) throw new RuntimeException('Die gespeicherten Palettenstaffeln sind nicht eindeutig.');
                $byQuantity[$quantity] = (int)$row['id'];
            }
            $insertRow = $pdo->prepare('INSERT INTO freight_tariff_price_rows(tariff_set_id,pallet_count,row_label,sort_order,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW())');
            $insertPrice = $pdo->prepare('INSERT INTO freight_tariff_prices(tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE net_price=VALUES(net_price),currency=VALUES(currency),updated_at=NOW()');
            foreach ($validation['rows'] as $row) {
                $id = $byQuantity[$row['pallet_count']] ?? 0;
                if (!$id) {
                    $insertRow->execute([$setId,$row['pallet_count'],$row['label'],$row['pallet_count'] > 0 ? $row['pallet_count']*10 : 100000]); $id = (int)$pdo->lastInsertId();
                }
                foreach ($row['prices'] as $number => $price) $insertPrice->execute([$setId,$id,$columnIds[$number],$price,'EUR']);
            }
            $layout = json_encode(['version'=>3,'kind'=>FreightMatrixPalletToll::SCHEMA,'components'=>FreightMatrixPalletToll::COLUMNS,'price_basis'=>'FP'], JSON_THROW_ON_ERROR);
            $pdo->prepare('UPDATE freight_tariff_sets SET tariff_basis=?,parcel_country_layout=?,zone_model_id=NULL,updated_by=?,updated_at=NOW() WHERE id=?')->execute(['custom',$layout,current_user_id(),$setId]);
            if ($owns) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT pallet_toll_import');
            return ['country_code'=>$set['country_code'],'zones'=>2,'rows'=>$validation['row_count'],'prices'=>$validation['price_count'],'replace_prices'=>$replace,'zone_model_id'=>0,'zone_model_action'=>'none','parcel_shipping'=>false,'parcel_shipping_marked'=>false];
        } catch (Throwable $error) {
            if ($owns && $pdo->inTransaction()) $pdo->rollBack();
            elseif (!$owns) { $pdo->exec('ROLLBACK TO SAVEPOINT pallet_toll_import'); $pdo->exec('RELEASE SAVEPOINT pallet_toll_import'); }
            throw $error;
        }
    }
}
