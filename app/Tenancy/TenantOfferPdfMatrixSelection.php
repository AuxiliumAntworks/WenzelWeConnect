<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;

/** Resolves matrices for an explicitly ordered list of freight blocks from a captured stand. */
final class TenantOfferPdfMatrixSelection
{
    public function select(array $stand, array $orderedBlockIds): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $content=$stand['content'];$offer=(int)$stand['offer_id'];$blocks=[];$matrices=[];
        foreach(['offer_block_instances','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
            if(!isset($content[$table])||!is_array($content[$table]))throw new DomainException('Unvollständiger Matrixstand.');
        }
        foreach($content['offer_block_instances'] as $block){
            $id=(int)($block['id']??0);
            if($id<1||isset($blocks[$id])||(int)($block['offer_id']??0)!==$offer)throw new DomainException('Ungültiger Angebotsbaustein.');
            $blocks[$id]=$block;
        }
        foreach($content['offer_freight_matrices'] as $matrix){
            $id=(int)($matrix['id']??0);$block=(int)($matrix['block_instance_id']??0);
            if($id<1||isset($matrices[$id])||(int)($matrix['offer_id']??0)!==$offer
                ||(isset($matrix['tenant_id'])&&(int)$matrix['tenant_id']!==(int)$stand['tenant_id'])
                ||($block>0&&!isset($blocks[$block])))throw new DomainException('Ungültiger Matrixbezug.');
            $stamp=$matrix['updated_at']??null;
            if($stamp!==null&&$stamp!==''){
                $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$stamp);
                if(!$parsed||$parsed->format('Y-m-d H:i:s')!==$stamp)throw new DomainException('Ungültiger Matrixzeitstand.');
            }
            $matrices[$id]=$matrix;
        }
        $seen=[];$selected=[];$used=[];
        foreach($orderedBlockIds as $id){
            if(!is_int($id)||$id<1||isset($seen[$id])||!isset($blocks[$id]))throw new DomainException('Ungültige Matrixreihenfolge.');
            $seen[$id]=true;$block=$blocks[$id];
            if((int)($block['is_enabled']??1)!==1)continue;
            $direct=array_filter($matrices,static fn($m)=>(int)($m['block_instance_id']??0)===$id);
            $candidates=$direct;
            if(!$candidates){
                try{$data=json_decode((string)($block['data_json']??'{}'),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültiger Tarifbezug im Baustein.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültiger Tarifbezug im Baustein.');
                $raw=$data['freight_tariff_set_id']??$data['tariff_set_id']??$data['freight_matrix_id']??$data['matrix_id']??0;
                if(!is_scalar($raw)||filter_var($raw,FILTER_VALIDATE_INT)===false||(int)$raw<0)throw new DomainException('Ungültiger Tarifbezug im Baustein.');
                $tariff=(int)$raw;
                if($tariff>0)$candidates=array_filter($matrices,static fn($m)=>(int)($m['block_instance_id']??0)===0&&(int)($m['source_tariff_set_id']??0)===$tariff);
            }
            // Same as the existing PDF: a freight block without saved matrix is not an error; TenantOfferPdfDocument prints the shared notice.
            if(!$candidates)continue;
            usort($candidates,static fn($a,$b)=>strcmp((string)($b['updated_at']??''),(string)($a['updated_at']??''))?:((int)$b['id']<=>(int)$a['id']));
            $matrix=$candidates[0];$matrixId=(int)$matrix['id'];
            if(isset($used[$matrixId]))throw new DomainException('Eine unzugeordnete Matrix passt zu mehreren Bausteinen. Bitte ausdrücklich zuordnen.');
            $used[$matrixId]=true;
            // Effective association is local to this render; the captured source remains unchanged.
            $matrix['block_instance_id']=$id;
            $selected[]=$matrix;
        }
        $result=$stand;
        $result['content']['offer_freight_matrices']=$selected;
        foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
            $result['content'][$table]=array_values(array_filter($content[$table],static fn($row)=>isset($used[(int)($row['offer_matrix_id']??0)])));
        }
        // This is a derived render input, not the original fingerprinted capture.
        unset($result['sha256']);
        return $result;
    }
}
