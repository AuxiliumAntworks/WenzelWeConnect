<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Captures the existing shared loading-unit abbreviation; never reads tariff prices. */
final class TenantOfferPdfMatrixLabels
{
    public function capture(PDO $pdo,array $stand): array
    {
        if(!$pdo->inTransaction())throw new \LogicException('Matrix labels require snapshot transaction');
        TenantOfferPdfLayout::assertStand($stand);
        $tenant=(int)$stand['tenant_id'];$offer=(int)$stand['offer_id'];
        $q=$pdo->prepare('SELECT id FROM offers WHERE id=? AND tenant_id=?');$q->execute([$offer,$tenant]);
        if((int)$q->fetchColumn()!==$offer)throw new DomainException('Fremdes Angebot für Matrixbeschriftung.');
        $selected=(new TenantOfferPdfMatrixSelection())->select($stand,$stand['structure']['freight_block_ids']);
        $blocks=array_column($selected['content']['offer_block_instances'],null,'id');$labels=[];$units=[];
        foreach($selected['content']['offer_freight_matrices'] as $matrix){
            $id=(int)$matrix['id'];$block=$blocks[(int)$matrix['block_instance_id']];
            $data=json_decode((string)($block['data_json']??'{}'),true,512,JSON_THROW_ON_ERROR);
            $fixed=match(strtoupper(trim((string)($matrix['price_basis']??'PAL')))){'LDM'=>'Lademeter','KG'=>'Gewicht','SHIPMENT'=>'Sendung',default=>''};
            if($fixed!==''){$labels[$id]=$fixed;continue;}
            $code=$data['freight_matrix_basis_pallet_type_code']??'';
            if(!is_scalar($code)&&$code!==null)throw new DomainException('Ungültiger Lademittelcode.');
            $code=trim((string)$code);if($code==='')$code=trim((string)($matrix['load_unit_code']??''));
            $label='Paletten';
            if($code!==''){
                $name=$data['freight_matrix_basis_pallet_type_name']??'';
                if(!is_scalar($name)&&$name!==null)throw new DomainException('Ungültiger Lademittelname.');
                $name=trim((string)$name)?:trim((string)($matrix['load_unit_name']??''));
                $label=$code==='default'?($name!==''?$name:$code):$code;
                if($code!=='default'){
                    if(!array_key_exists($code,$units)){
                        // Shared master data; no schema ensure or request-scoped value cache in READ ONLY.
                        if(\App\Core\DatabaseSchema::cachedTableExists($pdo,'freight_pallet_types')&&\App\Core\DatabaseSchema::cachedHasColumn($pdo,'freight_pallet_types','short_label')){
                            $q=$pdo->prepare('SELECT short_label,code FROM freight_pallet_types WHERE code=? LIMIT 1');$q->execute([$code]);
                            $units[$code]=$q->fetch(PDO::FETCH_ASSOC)?:[];
                        }else{$units[$code]=[];}
                    }
                    $label=trim((string)($units[$code]['short_label']??''))?:trim((string)($units[$code]['code']??''))?:$code;
                }
                if($label===''||strtolower($label)==='default')$label='Paletten';
            }
            $labels[$id]=$label;
        }
        return ['tenant_id'=>$tenant,'offer_id'=>$offer,'labels'=>$labels];
    }

    public function label(array $stand,int $matrix,string $fallback): string
    {
        if(!array_key_exists('matrix_labels',$stand))return $fallback;
        $captured=$stand['matrix_labels'];
        if(!is_array($captured)||(int)($captured['tenant_id']??0)!==(int)$stand['tenant_id']||(int)($captured['offer_id']??0)!==(int)$stand['offer_id'])throw new DomainException('Fremder Matrixbeschriftungsstand.');
        $label=$captured['labels'][$matrix]??null;
        if(!is_string($label)||trim($label)==='')throw new DomainException('Erfasste Matrixbeschriftung fehlt.');
        return $label;
    }
}
