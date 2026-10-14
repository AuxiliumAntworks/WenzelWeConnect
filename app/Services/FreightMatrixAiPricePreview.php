<?php
declare(strict_types=1);
namespace App\Services;

/** Alternative price display only; source values and import basis are never modified. */
final class FreightMatrixAiPricePreview
{
    public static function build(array $result,string $basis): array
    {
        $type=$result['mapping']['matrix_type'];
        $switchable=in_array($basis,['FP','VP'],true)&&in_array($type,['pallet_quantity','loading_meter'],true);
        foreach($result['mapping']['tiers'] as $tier){
            $label=(string)($tier['label_cell']['t']??'');
            if(in_array($tier['kind']??'', ['quantity_from','quantity_up_to'],true)||OfferFreightRowLabelService::isFrom($label)||OfferFreightRowLabelService::isUntil($label))$switchable=false;
        }
        $prices=[];
        foreach($result['preview']['rows'] as $i=>$row){
            $tier=$result['mapping']['tiers'][$i]??[];
            $quantity=(float)($tier['quantity']??$tier['loading_meter']??0);
            foreach($result['preview']['zone_numbers'] as $zone){
                $source=$row['prices'][$zone]??null;
                $unit=$shipment=$source;
                if($switchable&&$source!==null&&$quantity>0){
                    if($basis==='VP')$unit=round($source/$quantity,2);
                    else $shipment=round($source*$quantity,2);
                }
                $prices[$i][$zone]=['unit'=>$unit,'shipment'=>$shipment];
            }
        }
        return ['switchable'=>$switchable,'mode'=>$basis==='VP'?'shipment':'unit','prices'=>$prices];
    }
}
