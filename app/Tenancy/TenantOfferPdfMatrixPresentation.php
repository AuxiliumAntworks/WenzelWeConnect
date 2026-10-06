<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferFreightPdfDataService as Freight;
use DomainException;
use PDO;

/** Captures labels/order/PLZ only. Prices always remain in the saved offer cells. */
final class TenantOfferPdfMatrixPresentation
{
    public function capture(PDO $pdo,array $stand): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Matrix presentation requires snapshot transaction');
        TenantOfferPdfLayout::assertStand($stand);
        $tenant=(int)$stand['tenant_id'];$offer=(int)$stand['offer_id'];
        $q=$pdo->prepare('SELECT id FROM offers WHERE tenant_id=? AND id=?');$q->execute([$tenant,$offer]);
        if((int)$q->fetchColumn()!==$offer)throw new DomainException('Fremdes Angebot für Matrixdarstellung.');
        $selected=(new TenantOfferPdfMatrixSelection())->select($stand,$stand['structure']['freight_block_ids']);
        $resources=new TenantOfferResources($pdo);$allowed=[];
        $authorize=static function(string $kind,int $id)use($resources,$tenant,&$allowed):void{
            $key=$kind.':'.$id;if(!isset($allowed[$key])){$resources->require($tenant,$kind,$id);$allowed[$key]=true;}
        };
        $result=[];
        foreach($selected['content']['offer_freight_matrices'] as $matrix){
            $id=(int)$matrix['id'];$block=(int)$matrix['block_instance_id'];$set=(int)($matrix['source_tariff_set_id']??0);
            if($set>0)$authorize('tariff',$set);
            $matrixAuthorize=static function(string $kind,int $resource)use($authorize,$set):void{
                if($kind==='tariff'&&$set>0&&$resource!==$set)throw new DomainException('Matrixzone gehört zu einem anderen Tarif.');
                $authorize($kind,$resource);
            };
            [$rows,$cells]=self::sourceRows($selected,$id);
            $rowIndex=array_column($rows,null,'id');$lines=[];$savedRows=[];$savedZones=[];$zoneSources=[];
            // Match the existing SQL ordering before stable label sorting and model fallbacks.
            usort($cells,static fn($a,$b)=>((int)$a['zone_no']<=>(int)$b['zone_no'])?:((int)($rowIndex[(int)$a['offer_matrix_row_id']]['sort_order']??0)<=>(int)($rowIndex[(int)$b['offer_matrix_row_id']]['sort_order']??0))?:((int)$a['offer_matrix_row_id']<=>(int)$b['offer_matrix_row_id']));
            foreach($cells as $cell){
                $rowId=(int)$cell['offer_matrix_row_id'];$row=$rowIndex[$rowId]??throw new DomainException('Matrixzeile fehlt.');
                $source=(int)($row['source_price_row_id']??0);$source=$source>0?$source:$rowId;
                if(isset($savedRows[$source])&&$savedRows[$source]!==$rowId)throw new DomainException('Mehrere Matrixzeilen teilen denselben historischen Zeilenbezug.');
                $savedRows[$source]=$rowId;
                $zone=(int)$cell['zone_no'];$zoneId=(int)($cell['source_zone_id']??0);$zoneKey=$zoneId>0?(string)$zoneId:'zone_'.$zone;
                if(isset($savedZones[$zoneKey])&&$savedZones[$zoneKey]!==$zone)throw new DomainException('Mehrere Matrixspalten teilen denselben historischen Zonenbezug.');
                if(isset($zoneSources[$zone])&&$zoneSources[$zone]!==$zoneKey)throw new DomainException('Widersprüchlicher historischer Zonenbezug.');
                $savedZones[$zoneKey]=$zone;$zoneSources[$zone]=$zoneKey;
                $label=trim((string)($cell['zone_label']??''))?:'Zone '.$zone;
                $lines[]=['block_instance_id'=>$block,'tariff_set_id'=>$set,'price_row_id'=>$source,'row_label'=>$row['row_label'],
                    'customer_matrix_row_label'=>$row['row_label'],'from_text'=>$row['row_label'],'pallet_count'=>$row['pallet_count']??0,'row_sort_order'=>$row['sort_order']??100,
                    'zone_id'=>$zoneId,'zone_number'=>$zone,'zone_name'=>$label,'zone_sort_order'=>$zone,'zone_description'=>'',
                    'tariff_basis'=>$matrix['price_basis']??'PAL','net_price'=>0,'currency'=>'EUR'];
            }
            $lines=Freight::applySystemMatrixLabels($pdo,$lines,$matrixAuthorize);
            $groups=Freight::matrixGroups($lines,$block,$pdo,$matrixAuthorize);
            if(count($groups)!==1)throw new DomainException('Gespeicherte Matrixdarstellung ist unvollständig.');
            $group=reset($groups);$metaRows=[];$metaZones=[];
            foreach($group['rows'] as $key=>$row){
                $saved=$savedRows[$key]??throw new DomainException('Historischer Matrixzeilenbezug fehlt.');
                $metaRows[$saved]=['label'=>(string)$row['label'],'mode'=>(string)$row['mode'],'mode_label'=>(string)$row['mode_label']];
            }
            foreach($group['zones'] as $key=>$zone){
                $saved=$savedZones[$key]??throw new DomainException('Historischer Matrixzonenbezug fehlt.');
                $metaZones[$saved]=['label'=>(string)$zone['label'],'plz'=>(string)$zone['plz']];
            }
            $result[$id]=['source_sha256'=>self::sourceHash($selected,$matrix),'rows'=>$metaRows,'zones'=>$metaZones];
        }
        return ['tenant_id'=>$tenant,'offer_id'=>$offer,'matrices'=>$result];
    }

    public function apply(array $stand,array $matrix,array $group): array
    {
        if(!array_key_exists('matrix_presentation',$stand))return $group;
        $captured=$stand['matrix_presentation'];
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)$stand['tenant_id']||(int)($captured['offer_id']??0)!==(int)$stand['offer_id'])throw new DomainException('Fremder Matrixdarstellungsstand.');
        $meta=$captured['matrices'][(int)$matrix['id']]??null;
        if(!is_array($meta)||($meta['source_sha256']??null)!==self::sourceHash($stand,$matrix))throw new DomainException('Matrixdarstellung gehört nicht zum Angebotsstand.');
        foreach(['rows','zones'] as $kind){
            if(!is_array($meta[$kind]??null)||!$meta[$kind])throw new DomainException('Erfasste Matrixdarstellung fehlt.');
            $ordered=[];
            foreach($meta[$kind] as $id=>$values){
                if(!isset($group[$kind][$id])||!is_array($values))throw new DomainException('Fremder Matrixdarstellungsbezug.');
                $row=$group[$kind][$id];
                foreach($kind==='rows'?['label','mode','mode_label']:['label','plz'] as $key){
                    if(!is_string($values[$key]??null))throw new DomainException('Ungültige Matrixbeschriftung.');
                    $row[$key]=$values[$key];
                }
                $ordered[$id]=$row;
            }
            // Empty saved rows without any cells are omitted by the existing matrix SQL join.
            foreach($group[$kind] as $id=>$row)if(!isset($ordered[$id])&&($kind==='zones'||!empty($group['cells'][$id])))throw new DomainException('Matrixinhalt fehlt in der erfassten Darstellung.');
            $group[$kind]=$ordered;
        }
        return $group;
    }

    private static function sourceRows(array $stand,int $matrix): array
    {
        $result=[];
        foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table)$result[]=array_values(array_filter($stand['content'][$table],static fn($r)=>(int)$r['offer_matrix_id']===$matrix));
        return $result;
    }

    private static function sourceHash(array $stand,array $matrix): string
    {
        return hash('sha256',json_encode([$matrix,...self::sourceRows($stand,(int)$matrix['id'])],JSON_THROW_ON_ERROR));
    }
}
