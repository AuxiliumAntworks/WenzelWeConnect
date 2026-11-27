<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockNumberingService;
use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferStructureLayout;
use DomainException;

/** Internal composition plan. Rules must be explicitly captured/authorized, never resolved globally here. */
final class TenantOfferPdfStructure
{
    public function build(array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $rules=$stand['structure_rules']??null;
        if(!is_array($rules)||!$rules)throw new DomainException('Erfasste PDF-Strukturregeln fehlen.');
        $indexed=[];
        foreach($rules as $rule){
            if(!is_array($rule)||!is_string($rule['area_key']??null)||$rule['area_key']===''||isset($indexed[$rule['area_key']]))throw new DomainException('Ungültige PDF-Strukturregeln.');
            foreach(['sort_order','numbering_enabled','is_superblock','is_active'] as $field)if(!isset($rule[$field])||filter_var($rule[$field],FILTER_VALIDATE_INT)===false)throw new DomainException('Unvollständige PDF-Strukturregel.');
            $indexed[$rule['area_key']]=$rule;
        }
        $saved=$stand['content']['offer_block_instances']??null;
        if(!is_array($saved))throw new DomainException('Erfasste Angebotsbausteine fehlen.');
        $blocks=[];$seen=[];
        foreach($saved as $block){
            $block=TenantOfferPdfServiceResolution::row($stand,$block); // decision C11: bound catalog services
            $id=(int)($block['id']??0);
            if($id<1||isset($seen[$id])||(int)($block['offer_id']??0)!==(int)$stand['offer_id'])throw new DomainException('Ungültiger PDF-Bausteinbezug.');
            $seen[$id]=true;
            if((int)($block['is_enabled']??1)!==1)continue;
            $libraryId=(int)($block['block_id']??0);
            if($libraryId>0){
                $library=$stand['catalogs']['block'][$libraryId]??null;
                if(!is_array($library)||(int)($library['id']??0)!==$libraryId)throw new DomainException('Erfasster Bausteinkatalog fehlt.');
                foreach(['name'=>'library_name','code'=>'library_code','block_type'=>'block_type','config_json'=>'config_json',
                    'default_data_json'=>'library_default_data_json','default_content'=>'library_default_content',
                    'default_text_align'=>'default_text_align','structure_area_key'=>'library_structure_area_key',
                    'group_code'=>'library_group_code','default_display_number'=>'library_default_display_number'] as $source=>$target)$block[$target]=$library[$source]??null;
                if(trim((string)($block['block_code']??''))==='')$block['block_code']=$library['code']??'';
                if(trim((string)($block['group_code']??''))==='')$block['group_code']=$library['group_code']??'';
            }
            foreach(['data_json','library_default_data_json','config_json'] as $field){
                if(($block[$field]??'')==='')continue;
                if($block[$field]===null)continue;
                try{$data=json_decode($block[$field],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Bausteindaten.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
            }
            $blocks[]=$block;
        }
        foreach($blocks as $block){
            $id=(int)$block['id'];$parent=(int)($block['structure_parent_id']??0);
            if($parent>0&&($parent===$id||!isset($seen[$parent])))throw new DomainException('Ungültiger PDF-Elternbezug.');
            foreach(\App\Services\OfferBlockDataService::structureChildData($block) as $children){
                // 27.11.2026 (Wenzel-Umschaltung, alle Mandanten): Kopierte Angebote verweisen teils noch auf Bausteine des
                // Quellangebots; der bisherige Weg (OfferStructureLayout) ignoriert unbekannte IDs. Selbstbezug bleibt unzulässig.
                foreach($children as $child)if($child===$id)throw new DomainException('Ungültiger PDF-Kindbezug.');
            }
        }
        $layout=new OfferStructureLayout($indexed);
        foreach($blocks as $block){
            $area=$layout->area($block);
            if(!isset($indexed[$area]))throw new DomainException('PDF-Strukturbereich ist nicht freigegeben: '.$area);
            $parentArea=$layout->parentAreaForChild($area);
            if($parentArea!==''&&!isset($indexed[$parentArea]))throw new DomainException('PDF-Überbereich ist nicht freigegeben.');
        }
        $blocks=\App\Services\OfferPdfCompanySection::blocks($blocks,\App\Services\OfferPdfCompanySection::fromStand($stand));
        $numbers=OfferBlockNumberingService::visibleNumbers($blocks,$layout);
        foreach($blocks as &$block)$block['display_number']=$numbers[(int)$block['id']]??'';
        unset($block);
        $units=$layout->units($blocks);$ordered=[];$freight=[];$used=[];
        foreach($units as $unit){
            foreach(array_merge([$unit['parent']],$unit['children']) as $block){
                $id=(int)$block['id'];
                if(isset($used[$id]))throw new DomainException('Doppelte PDF-Bausteinzuordnung.');
                $used[$id]=true;$ordered[]=$block;
                if(OfferBlockEditorRegistry::isFreightMatrix($block))$freight[]=$id;
            }
        }
        foreach($blocks as $block){
            if(!isset($used[(int)$block['id']])&&!\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block))throw new DomainException('Aktiver Baustein fehlt in der PDF-Struktur.');
        }
        return ['units'=>$units,'blocks'=>$ordered,'numbers'=>$numbers,'freight_block_ids'=>$freight];
    }
}
