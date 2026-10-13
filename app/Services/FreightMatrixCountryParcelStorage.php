<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Stores the new typed matrix in the existing grid; no geographic zones are invented. */
final class FreightMatrixCountryParcelStorage
{
    public const BASIS = 'PARCEL_COUNTRIES';

    public static function import(PDO $pdo, int $setId, array $validation, bool $replace): array
    {
        if (empty($validation['ok']) || ($validation['schema'] ?? '') !== 'parcel_country_weights') throw new RuntimeException('Ungültige Paket-Ländertabelle.');
        if (!\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_tariff_sets', 'parcel_country_layout') || !\App\Core\DatabaseSchema::cachedHasColumn($pdo, 'offer_freight_matrices', 'parcel_country_layout')) throw new RuntimeException('Für Paket-Ländertabellen bitte zuerst Migration 405 bereitstellen.');
        $owns = !$pdo->inTransaction();
        if ($owns) $pdo->beginTransaction();
        else $pdo->exec('SAVEPOINT parcel_country_import');
        try {
            $stmt=$pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id FOR UPDATE');
            $stmt->execute([':id'=>$setId]); $set=$stmt->fetch();
            if (!$set) throw new RuntimeException('Matrix wurde nicht gefunden.');
            $existing=$pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=:id ORDER BY sort_order,id');
            $existing->execute([':id'=>$setId]); $oldRows=$existing->fetchAll();
            if ($oldRows && ($set['tariff_basis'] ?? '') !== self::BASIS) throw new RuntimeException('Die Paket-Ländertabelle benötigt eine neue Angebotsmatrix.');
            $layout=$validation['metadata']['parcel_country_layout'];
            $oldLayout=json_decode((string)($set['parcel_country_layout'] ?? ''),true) ?: [];
            if ($oldRows && ($oldLayout['columns'] ?? []) != $layout['columns']) {
                throw new RuntimeException('Geänderte Gewichtsspalten benötigen eine neue Angebotsmatrix.');
            }
            if (!$replace) {
                $layout['countries']=array_replace($oldLayout['countries'] ?? [],$layout['countries']);
            }
            $zoneMap=[];
            foreach ($layout['columns'] as $number=>$column) {
                $find=$pdo->prepare('SELECT id,description FROM freight_tariff_zones WHERE tariff_set_id=:id AND zone_number=:number');
                $find->execute([':id'=>$setId, ':number'=>$number]); $old=$find->fetch();
                $description=json_encode(['parcel_kind'=>$column['kind'],'weight_to_kg'=>$column['weight_to_kg']], JSON_THROW_ON_ERROR);
                if ($old && !$replace && $old['description']!==$description) throw new RuntimeException('Gewichtsspalten unterscheiden sich vom vorhandenen Paketimport.');
                if ($old) {
                    $zoneMap[$number]=(int)$old['id'];
                    $pdo->prepare('UPDATE freight_tariff_zones SET zone_name=:label,description=:description,updated_at=NOW() WHERE id=:id')->execute([':label'=>$column['label'],':description'=>$description,':id'=>$old['id']]);
                } else {
                    $pdo->prepare('INSERT INTO freight_tariff_zones (tariff_set_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES (:id,:number,:label,:description,:sort,NOW(),NOW())')->execute([':id'=>$setId,':number'=>$number,':label'=>$column['label'],':description'=>$description,':sort'=>$number*10]);
                    $zoneMap[$number]=(int)$pdo->lastInsertId();
                }
            }
            if ($replace) {
                $pdo->prepare('DELETE FROM freight_tariff_prices WHERE tariff_set_id=:id')->execute([':id'=>$setId]);
                $pdo->prepare('DELETE FROM freight_tariff_price_rows WHERE tariff_set_id=:id')->execute([':id'=>$setId]);
                $oldRows=[];
            }
            $oldByCountry=[];
            foreach ($oldRows as $row) {
                $code=FreightMatrixCountryParcelParser::countryCode($row['row_label']);
                if ($code===null || isset($oldByCountry[$code])) throw new RuntimeException('Vorhandene Länderzeilen sind nicht eindeutig.');
                $oldByCountry[$code]=$row;
            }
            $layout['row_countries']=[];
            $sort=10;
            foreach ($oldByCountry as $code=>$oldRow) {
                $layout['row_countries'][(int)$oldRow['id']]=$code;
                $sort=max($sort,(int)$oldRow['sort_order']+10);
            }
            foreach ($validation['rows'] as $row) {
                $id=(int)($oldByCountry[$row['country_code']]['id'] ?? 0);
                if (!$id) {
                    $pdo->prepare('INSERT INTO freight_tariff_price_rows (tariff_set_id,pallet_count,row_label,info_text,sort_order,created_at,updated_at) VALUES (:set,1,:label,:info,:sort,NOW(),NOW())')->execute([':set'=>$setId,':label'=>$row['label'],':info'=>$row['info'],':sort'=>$sort]);
                    $id=(int)$pdo->lastInsertId();
                } else {
                    $pdo->prepare('UPDATE freight_tariff_price_rows SET row_label=:label,info_text=:info,sort_order=:sort,updated_at=NOW() WHERE id=:id')->execute([':label'=>$row['label'],':info'=>$row['info'],':sort'=>$oldByCountry[$row['country_code']]['sort_order'],':id'=>$id]);
                }
                $layout['row_countries'][$id]=$row['country_code'];
                foreach ($row['prices'] as $column=>$price) {
                    $params=[':row'=>$id,':zone'=>$zoneMap[$column]];
                    if ($price===null) {
                        // Explicitly unavailable also removes a price on an update import.
                        $pdo->prepare('DELETE FROM freight_tariff_prices WHERE price_row_id=:row AND zone_id=:zone')->execute($params);
                    } else {
                        $pdo->prepare('INSERT INTO freight_tariff_prices (tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES (:set,:row,:zone,:price,"EUR",NOW(),NOW()) ON DUPLICATE KEY UPDATE net_price=VALUES(net_price),updated_at=NOW()')->execute($params+[':set'=>$setId,':price'=>$price]);
                    }
                }
                $sort+=10;
            }
            $pdo->prepare('UPDATE freight_tariff_sets SET tariff_basis=:basis,parcel_country_layout=:layout,zone_model_id=NULL,updated_by=:actor,updated_at=NOW() WHERE id=:id')->execute([':basis'=>self::BASIS,':layout'=>json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),':actor'=>current_user_id(),':id'=>$setId]);
            if ($owns) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT parcel_country_import');
            return ['country_code'=>'','zones'=>count($zoneMap),'rows'=>$validation['row_count'],'prices'=>$validation['price_count'],'replace_prices'=>$replace,'zone_model_id'=>0,'zone_model_action'=>'none','parcel_shipping'=>true,'parcel_shipping_marked'=>false];
        } catch (Throwable $error) {
            if ($owns && $pdo->inTransaction()) $pdo->rollBack();
            elseif (!$owns) { $pdo->exec('ROLLBACK TO SAVEPOINT parcel_country_import'); $pdo->exec('RELEASE SAVEPOINT parcel_country_import'); }
            throw $error;
        }
    }
}
