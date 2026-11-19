<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Views\OfferFreightPdfRenderer;
use DomainException;

/** Pure rendering of saved offer matrices. No fallback to live tariffs or legacy offer lines. */
final class TenantOfferPdfMatrices
{
    /** Render freight blocks in the explicitly captured canonical document structure. */
    public function renderForStructure(array $stand): array
    {
        $structure=(new TenantOfferPdfStructure())->build($stand);
        return $this->renderForBlocks($stand,$structure['freight_block_ids']);
    }

    /** Caller supplies freight block IDs in the already resolved document order. */
    public function renderForBlocks(array $stand,array $orderedBlockIds): array
    {
        return $this->render((new TenantOfferPdfMatrixSelection())->select($stand,$orderedBlockIds));
    }

    public function render(array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $content=$stand['content'];$offerId=(int)$stand['offer_id'];
        foreach(['offer_block_instances','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
            if(!isset($content[$table])||!is_array($content[$table]))throw new DomainException('Unvollständiger Matrixstand.');
        }
        $matrices=[];$rows=[];$cells=[];$blocks=[];
        foreach($content['offer_block_instances']??[] as $block){
            if((int)($block['offer_id']??0)!==$offerId)throw new DomainException('Fremder Matrixbaustein.');
            $blocks[(int)$block['id']]=$block;
        }
        foreach($content['offer_freight_matrices']??[] as $matrix){
            $id=(int)($matrix['id']??0);
            if($id<1 || isset($matrices[$id]) || (int)($matrix['offer_id']??0)!==$offerId)throw new DomainException('Fremder oder doppelter Matrixstand.');
            if(isset($matrix['tenant_id'])&&(int)$matrix['tenant_id']!==(int)$stand['tenant_id'])throw new DomainException('Fremder Matrixmandant.');
            $block=(int)($matrix['block_instance_id']??0);
            if($block>0&&!isset($blocks[$block]))throw new DomainException('Matrixbaustein fehlt.');
            $matrices[$id]=$matrix;
        }
        foreach($content['offer_freight_matrix_rows']??[] as $row){
            $matrix=(int)($row['offer_matrix_id']??0);$id=(int)($row['id']??0);
            if(!isset($matrices[$matrix])||$id<1||isset($rows[$matrix][$id]))throw new DomainException('Ungültige Matrixzeile.');
            $rows[$matrix][$id]=$row;
        }
        foreach($content['offer_freight_matrix_cells']??[] as $cell){
            $matrix=(int)($cell['offer_matrix_id']??0);$row=(int)($cell['offer_matrix_row_id']??0);$zone=(int)($cell['zone_no']??0);
            if(!isset($rows[$matrix][$row])||$zone<1||isset($cells[$matrix][$row][$zone]))throw new DomainException('Ungültiger Matrixzellenbezug.');
            if(!array_key_exists('price',$cell)||$cell['price']===null||!is_numeric($cell['price'])||!is_finite((float)$cell['price']))throw new DomainException('Gespeicherter Matrixpreis fehlt oder ist ungültig.');
            $cells[$matrix][$row][$zone]=$cell;
        }
        $spacingTiers=\App\Services\FreightMatrixPdfSpacingService::capturedTiers($stand);
        $result=[];
        foreach($matrices as $id=>$matrix){
            $block=(int)($matrix['block_instance_id']??0);
            if($block>0&&(int)($blocks[$block]['is_enabled']??1)!==1)continue;
            $group=['tariff_basis'=>\App\Services\FreightMatrixPalletToll::isMatrix($matrix) ? \App\Services\FreightMatrixPalletToll::BASIS : (string)($matrix['price_basis']??''),'title'=>(string)($matrix['name']??''),'zones'=>[],'rows'=>[],'cells'=>[]];
            $currency=null;
            foreach($rows[$id]??[] as $rowId=>$row){
                $label=trim((string)($row['row_label']??''));
                if($label===''&&!isset($stand['matrix_presentation']))throw new DomainException('Gespeicherte Matrixzeilenbeschriftung fehlt.');
                $group['rows'][$rowId]=['id'=>$rowId,'label'=>$label,'sort'=>(int)($row['sort_order']??0),'mode'=>''];
                foreach($cells[$id][$rowId]??[] as $zone=>$cell){
                    $name=trim((string)($cell['zone_label']??''));if($name==='')$name='Zone '.$zone;
                    if(isset($group['zones'][$zone])&&$group['zones'][$zone]['label']!==$name&&!isset($stand['matrix_presentation']))throw new DomainException('Widersprüchliche Matrixzonenbeschriftung.');
                    $unit=strtoupper(trim((string)($cell['currency']??$matrix['currency']??'')));
                    if(!preg_match('/^[A-Z]{3}$/D',$unit)||($currency!==null&&$currency!==$unit))throw new DomainException('Uneindeutige Matrixwährung.');
                    $currency=$unit;
                    $group['zones'][$zone]=['id'=>$zone,'label'=>$name,'plz'=>'','sort'=>$zone,'zone_number'=>$zone]; // 12.11.2026: Zonenüberschrift „Zone <Nummer>“ bei Gebiets-Freitext
                    $group['cells'][$rowId][$zone]=['price'=>(float)$cell['price'],'currency'=>$unit];
                }
            }
            uasort($group['rows'],static fn($a,$b)=>($a['sort']<=>$b['sort'])?:($a['id']<=>$b['id']));
            ksort($group['zones'],SORT_NUMERIC);
            if(!$group['rows']||!$group['zones'])throw new DomainException('Gespeicherte Angebotsmatrix ist leer.');
            $group['first_column_label']=match(strtoupper((string)($matrix['price_basis']??'PAL'))){
                'PARCEL_COUNTRIES'=>'Land','LDM'=>'Lademeter','KG'=>'Gewicht','SHIPMENT'=>'Sendung',default=>trim((string)($matrix['load_unit_code']??''))?:'Paletten'};
            $basis=[];
            $json=$blocks[$block]['data_json']??null;
            if($json!==null&&$json!==''){
                try{$data=json_decode($json,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige Matrixgrunddaten.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültige Matrixgrunddaten.');
                if (isset($data[\App\Services\OfferFreightLoadingUnits::DATA])) $basis[\App\Services\OfferFreightLoadingUnits::DATA] = $data[\App\Services\OfferFreightLoadingUnits::DATA];
                $basis[\App\Services\OfferFreightPriceUnit::DATA] = \App\Services\OfferFreightPriceUnit::snapshot($data);
                foreach($data as $key=>$value)if($key !== \App\Services\OfferFreightLoadingUnits::DATA && str_starts_with((string)$key,'freight_matrix_basis_')){
                    if($value!==null&&!is_scalar($value))throw new DomainException('Ungültiger Matrixgrundwert.');
                    $basis[$key]=$value;
                }
                foreach(['length','width'] as $dimension){
                    $key='freight_matrix_basis_pallet_'.$dimension.'_cm';
                    if(trim((string)($basis[$key]??''))==='')$basis[$key]=$data['freight_matrix_assistant_'.$dimension.'_cm']??'';
                    if(!is_scalar($basis[$key])&&$basis[$key]!==null)throw new DomainException('Ungültige Matrixabmessung.');
                }
            }
            foreach(['pallet_type_code'=>'load_unit_code','pallet_type_name'=>'load_unit_name','pallet_height_cm'=>'height_cm',
                'weight_from'=>'weight_from_kg','weight_to'=>'weight_to_kg','stackable'=>'stackable','description'=>'description'] as $target=>$source){
                $key='freight_matrix_basis_'.$target;
                if(trim((string)($basis[$key]??''))==='')$basis[$key]=$matrix[$source]??'';
            }
            $group=(new TenantOfferPdfMatrixPresentation())->apply($stand,$matrix,$group);
            $group['first_column_label']=(new TenantOfferPdfMatrixLabels())->label($stand,$id,$group['first_column_label']);
            if (($matrix['price_basis']??'') === 'PARCEL_COUNTRIES') $group=\App\Services\ParcelCountryMatrixPresentation::apply($group,(string)($matrix['parcel_country_layout']??''));
            $group['bulkiness_rules_json']=(string)($matrix['bulkiness_rules_json']??'');
            $html=OfferFreightPdfRenderer::html(['groups'=>[$group],'block_data'=>$basis], \App\Services\OfferPdfTemplateLayout::kindFromStand($stand), $spacingTiers);
            $result[$id]=['matrix_id'=>$id,'block_instance_id'=>$block,'html'=>$html];
        }
        return $result;
    }
}
