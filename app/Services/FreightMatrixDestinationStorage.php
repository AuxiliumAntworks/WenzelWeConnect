<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;

/** Uses existing grid columns for exact destinations, never creates a geographic zone model. */
final class FreightMatrixDestinationStorage
{
    public static function import(PDO $pdo,int $setId,array $validation,bool $replace): array
    {
        if(empty($validation['ok']) || ($validation['schema']??'')!=='ibc_destinations') throw new RuntimeException('Ungültige IBC-Ortsmatrix.');
        if(!\App\Core\DatabaseSchema::cachedHasColumn($pdo,'freight_tariff_sets','parcel_country_layout') || !\App\Core\DatabaseSchema::cachedHasColumn($pdo,'offer_freight_matrices','parcel_country_layout')) throw new RuntimeException('Für Ortsmatrizen muss das Matrix-Metadatenschema (Migration 405) bereitstehen.');
        $owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();else $pdo->exec('SAVEPOINT destination_import');
        try {
            $read=$pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=? FOR UPDATE');$read->execute([$setId]);$set=$read->fetch();
            if(!$set) throw new RuntimeException('Matrix wurde nicht gefunden.');
            if(strtoupper((string)($set['pallet_type_code']?:$set['loading_equipment_code']))!=='IBC') throw new RuntimeException('Für die IBC-Ortsmatrix bitte das Lademittel IBC wählen.');
            $read=$pdo->prepare('SELECT * FROM freight_tariff_price_rows WHERE tariff_set_id=? ORDER BY sort_order,id');$read->execute([$setId]);$oldRows=$read->fetchAll();
            $layout=['version'=>2,'kind'=>'ibc_destinations','destinations'=>$validation['metadata']['destinations']];
            $columnRead=$pdo->prepare('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=?');$columnRead->execute([$setId]);$hasColumns=(int)$columnRead->fetchColumn()>0;
            if(($oldRows || $hasColumns) && (($set['tariff_basis']??'')!==FreightMatrixDestinationParser::BASIS || json_decode($set['parcel_country_layout']??'',true)!=$layout)) throw new RuntimeException('Geänderte Orte benötigen eine neue Angebotsmatrix.');
            $zoneMap=[];
            foreach($layout['destinations'] as $number=>$destination) {
                $read=$pdo->prepare('SELECT id FROM freight_tariff_zones WHERE tariff_set_id=? AND zone_number=?');$read->execute([$setId,$number]);$id=(int)$read->fetchColumn();
                if(!$id) {
                    $pdo->prepare('INSERT INTO freight_tariff_zones(tariff_set_id,zone_number,zone_name,description,sort_order,created_at,updated_at) VALUES(?,?,?,?,?,NOW(),NOW())')->execute([$setId,$number,$destination['label'],json_encode($destination,JSON_THROW_ON_ERROR),$number*10]);$id=(int)$pdo->lastInsertId();
                }
                $zoneMap[$number]=$id;
            }
            if($replace) {
                $pdo->prepare('DELETE FROM freight_tariff_prices WHERE tariff_set_id=?')->execute([$setId]);
                $pdo->prepare('DELETE FROM freight_tariff_price_rows WHERE tariff_set_id=?')->execute([$setId]);$oldRows=[];
            }
            $byQuantity=[];foreach($oldRows as $row){if(isset($byQuantity[(int)$row['pallet_count']]))throw new RuntimeException('Vorhandene IBC-Mengen sind nicht eindeutig.');$byQuantity[(int)$row['pallet_count']]=$row;}
            foreach($validation['rows'] as $row) {
                $id=(int)($byQuantity[$row['pallet_count']]['id']??0);
                if(!$id) {
                    $pdo->prepare('INSERT INTO freight_tariff_price_rows(tariff_set_id,pallet_count,row_label,sort_order,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW())')->execute([$setId,$row['pallet_count'],$row['label'],$row['pallet_count']*10]);$id=(int)$pdo->lastInsertId();
                }
                foreach($row['prices'] as $number=>$price) $pdo->prepare('INSERT INTO freight_tariff_prices(tariff_set_id,price_row_id,zone_id,net_price,currency,created_at,updated_at) VALUES(?,?,?,?,"EUR",NOW(),NOW()) ON DUPLICATE KEY UPDATE net_price=VALUES(net_price),updated_at=NOW()')->execute([$setId,$id,$zoneMap[$number],$price]);
            }
            $pdo->prepare('UPDATE freight_tariff_sets SET tariff_basis=?,parcel_country_layout=?,zone_model_id=NULL,updated_by=?,updated_at=NOW() WHERE id=?')->execute([FreightMatrixDestinationParser::BASIS,json_encode($layout,JSON_THROW_ON_ERROR),current_user_id(),$setId]);
            if($owns)$pdo->commit();else $pdo->exec('RELEASE SAVEPOINT destination_import');
            return ['country_code'=>'','zones'=>count($zoneMap),'rows'=>$validation['row_count'],'prices'=>$validation['price_count'],'replace_prices'=>$replace,'zone_model_id'=>0,'zone_model_action'=>'none','parcel_shipping'=>false,'parcel_shipping_marked'=>false];
        } catch(Throwable $e) {if($owns&&$pdo->inTransaction())$pdo->rollBack();elseif(!$owns){$pdo->exec('ROLLBACK TO SAVEPOINT destination_import');$pdo->exec('RELEASE SAVEPOINT destination_import');}throw $e;}
    }
}
