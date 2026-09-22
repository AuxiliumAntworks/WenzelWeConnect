<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use App\Core\DatabaseSchema;

/** Copy saved calculation rows, remapping every offer-local foreign key. */
final class TenantOfferCloneChildren
{
    public function __construct(private readonly PDO $pdo){}
    private function insert(string $table,array $row,int $actor): int
    {
        unset($row['id']);
        foreach(['created_by','updated_by'] as $field)if(array_key_exists($field,$row))$row[$field]=$actor;
        foreach(['created_at','updated_at'] as $field)if(array_key_exists($field,$row))$row[$field]=date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO '.$table.' (`'.implode('`,`',array_keys($row)).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
        return (int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable($table):$this->pdo->lastInsertId());
    }
    private function rows(string $table,int $offer): array
    {
        if(!DatabaseSchema::tableExists($this->pdo,$table))return [];
        $s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_id=? ORDER BY id');$s->execute([$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    private function tariffReferences(int $tenant,array $row): void
    {
        $resources=new TenantOfferResources($this->pdo);
        foreach(['zone_id'=>'freight_tariff_zones','source_zone_id'=>'freight_tariff_zones','price_row_id'=>'freight_tariff_price_rows','source_price_row_id'=>'freight_tariff_price_rows'] as $key=>$table){
            if(empty($row[$key]))continue;
            $s=$this->pdo->prepare('SELECT tariff_set_id FROM '.$table.' WHERE id=?');$s->execute([(int)$row[$key]]);$parent=(int)$s->fetchColumn();
            if(!$parent)throw new DomainException('Ungültiger Tarifbezug.');
            $resources->require($tenant,'tariff',$parent);
        }
        if(!empty($row['zone_model_id']))$resources->require($tenant,'zone_model',(int)$row['zone_model_id']);
    }
    private function mapped(array $map,mixed $id): ?int
    {
        if(!(int)$id)return null;
        return $map[(int)$id]??throw new DomainException('Kalkulationsbezug liegt außerhalb des Ursprungsangebots.');
    }
    public function copy(int $tenant,int $source,int $target,array $blocks,int $actor): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Clone requires a transaction');
        $access=new TenantOfferAccess($this->pdo);$resources=new TenantOfferResources($this->pdo);
        foreach($this->rows('offer_block_instances',$source) as $row){
            if(!empty($row['tenant_id'])&&(int)$row['tenant_id']!==$tenant)throw new DomainException('Fremde Bausteinzuordnung.');
            if(!empty($row['block_id']))$resources->require($tenant,'block',(int)$row['block_id']);
            $new=$this->mapped($blocks,$row['id']);
            $sets=[];$params=[];
            if(array_key_exists('structure_parent_id',$row)){$sets[]='structure_parent_id=?';$params[]=$this->mapped($blocks,$row['structure_parent_id']);}
            if(array_key_exists('data_json',$row)){
                $json=trim((string)$row['data_json']);
                try{$data=$json===''?[]:json_decode($json,true,512,JSON_THROW_ON_ERROR);}
                catch(\JsonException $error){throw new DomainException('Bausteindaten sind beschädigt und können nicht kopiert werden.',0,$error);}
                if(!is_array($data))throw new DomainException('Bausteindaten sind kein gültiges Objekt.');
                if(is_array($data)){$this->rewrite($data,$blocks,$resources,$tenant);$sets[]='data_json=?';$params[]=json_encode($data,JSON_THROW_ON_ERROR);}
            }
            if($sets){$params[]=$new;$params[]=$target;$this->pdo->prepare('UPDATE offer_block_instances SET '.implode(',',$sets).' WHERE id=? AND offer_id=?')->execute($params);}
        }
        $sections=[];
        foreach($this->rows('offer_sections',$source) as $row){$old=(int)$row['id'];$row['offer_id']=$target;$sections[$old]=$this->insert('offer_sections',$row,$actor);}
        foreach($this->rows('offer_items',$source) as $row){$row['offer_id']=$target;if(array_key_exists('section_id',$row))$row['section_id']=$this->mapped($sections,$row['section_id']);$this->insert('offer_items',$row,$actor);}
        $lineMap=[];$matrixMap=[];
        foreach(['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments','offer_locations'] as $table){
            foreach($this->rows($table,$source) as $row){
                $row['offer_id']=$target;
                if(array_key_exists('tenant_id',$row)){if((int)$row['tenant_id']>0&&(int)$row['tenant_id']!==$tenant)throw new DomainException('Fremde Matrixzuordnung.');$row['tenant_id']=$tenant;}
                if(array_key_exists('offer_matrix_id',$row))$row['offer_matrix_id']=$this->mapped($matrixMap,$row['offer_matrix_id']);
                if(array_key_exists('block_instance_id',$row))$row['block_instance_id']=$this->mapped($blocks,$row['block_instance_id']);
                foreach(['tariff_set_id','freight_tariff_set_id','source_tariff_set_id'] as $field)if(!empty($row[$field]))$resources->require($tenant,'tariff',(int)$row[$field]);
                // Matrix child rows are copied separately below when their parent is offer-local.
                $this->tariffReferences($tenant,$row);
                $old=(int)$row['id'];$new=$this->insert($table,$row,$actor);
                if($table==='offer_freight_tariff_lines')$lineMap[$old]=$new;
                if($table==='offer_freight_matrices'){$matrixMap[$old]=$new;$this->matrixChildren($old,$new,$actor,$lineMap,$tenant);}
            }
        }
        foreach($this->rows('offer_contact_assignments',$source) as $row){$access->contact($tenant,(int)$row['contact_id']);$row['offer_id']=$target;$this->insert('offer_contact_assignments',$row,$actor);}
    }
    private function rewrite(array &$data,array $blocks,TenantOfferResources $resources,int $tenant): void
    {
        foreach($data as $key=>&$value){
            if(in_array($key,['logistics_child_ids','contact_child_ids'],true)&&is_array($value))$value=array_map(fn($id)=>$this->mapped($blocks,$id),$value);
            elseif(in_array($key,['block_instance_id','structure_parent_id'],true)&&$value)$value=$this->mapped($blocks,$value);
            elseif(in_array($key,['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id'],true)&&$value)$resources->require($tenant,'tariff',(int)$value);
            elseif(is_array($value))$this->rewrite($value,$blocks,$resources,$tenant);
        }unset($value);
    }
    private function matrixChildren(int $source,int $target,int $actor,array $lines,int $tenant): void
    {
        $rowMap=[];
        foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
            if(!DatabaseSchema::tableExists($this->pdo,$table))continue;
            $s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_matrix_id=? ORDER BY id');$s->execute([$source]);
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
                $this->tariffReferences($tenant,$row);
                $old=(int)$row['id'];$row['offer_matrix_id']=$target;
                if($table==='offer_freight_matrix_cells'){
                    $row['offer_matrix_row_id']=$this->mapped($rowMap,$row['offer_matrix_row_id']);
                    $row['source_offer_line_id']=$this->mapped($lines,$row['source_offer_line_id']);
                }
                $new=$this->insert($table,$row,$actor);
                if($table==='offer_freight_matrix_rows')$rowMap[$old]=$new;
            }
        }
    }
}
