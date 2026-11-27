<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use App\Core\DatabaseSchema;

/** Copy saved calculation rows, remapping every offer-local foreign key. */
final class TenantOfferCloneChildren
{
    private array $sourceRows=[];
    private array $matrixRows=[];
    private array $parents=[];
    private array $permitted=[];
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
        if(array_key_exists($table,$this->sourceRows))return $this->sourceRows[$table];
        if(!DatabaseSchema::tableExists($this->pdo,$table))return [];
        $s=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_id=? ORDER BY id');$s->execute([$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    private function requireResource(int $tenant,string $kind,int $id): void
    {
        if(!isset($this->permitted[$kind][$id]))throw new DomainException('Kalkulationsgrundlage oder Vorlage ist für diesen Mandanten nicht freigegeben.');
    }
    /** Per-copy preflight only: never cache permissions across calls/transactions. */
    private function prepareReferences(int $tenant,int $source): void
    {
        $this->sourceRows=$this->matrixRows=$this->parents=$this->permitted=[];
        $all=[];
        foreach(['offer_block_instances','offer_sections','offer_items','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments','offer_locations','offer_contact_assignments'] as $table) {
            $rows=$this->rows($table,$source);$this->sourceRows[$table]=$rows;
            if(in_array($table,['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments','offer_locations'],true))array_push($all,...$rows);
        }
        $matrices=array_column($this->sourceRows['offer_freight_matrices'],'id');
        foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table) {
            if(!DatabaseSchema::tableExists($this->pdo,$table))continue;
            foreach(array_chunk($matrices,500) as $chunk) {
                $stmt=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE offer_matrix_id IN ('.implode(',',array_fill(0,count($chunk),'?')).') ORDER BY id');$stmt->execute($chunk);
                foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){$this->matrixRows[$table][(int)$row['offer_matrix_id']][]=$row;$all[]=$row;}
            }
        }
        $refs=[];$parents=[];
        $collect=function(array $row,bool $json=false) use(&$collect,&$refs,&$parents):void {
            foreach($row as $key=>$value) {
                if(is_array($value)){if($json)$collect($value,true);continue;}
                if(!$value)continue;
                if(in_array($key,$json?['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id']:['tariff_set_id','freight_tariff_set_id','source_tariff_set_id'],true))$refs['tariff'][(int)$value]=true;
                if(!$json&&$key==='zone_model_id')$refs['zone_model'][(int)$value]=true;
                if(!$json&&in_array($key,['zone_id','source_zone_id'],true))$parents['freight_tariff_zones'][(int)$value]=true;
                if(!$json&&in_array($key,['price_row_id','source_price_row_id'],true))$parents['freight_tariff_price_rows'][(int)$value]=true;
            }
        };
        foreach($all as $row)$collect($row);
        foreach($this->sourceRows['offer_block_instances'] as $row) {
            if(!empty($row['block_id']))$refs['block'][(int)$row['block_id']]=true;
            if(isset($row['data_json'])&&trim((string)$row['data_json'])!=='') {
                try{$data=json_decode($row['data_json'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Bausteindaten sind beschädigt.',0,$error);}
                if(!is_array($data))throw new DomainException('Bausteindaten sind kein gültiges Objekt.');
                $collect($data,true);
            }
        }
        foreach($parents as $table=>$ids) {
            foreach(array_chunk(array_keys($ids),500) as $chunk) {
                $stmt=$this->pdo->prepare('SELECT id,tariff_set_id FROM '.$table.' WHERE id IN ('.implode(',',array_fill(0,count($chunk),'?')).')');$stmt->execute($chunk);
                foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){$this->parents[$table][(int)$row['id']]=(int)$row['tariff_set_id'];$refs['tariff'][(int)$row['tariff_set_id']]=true;}
            }
            if(count($this->parents[$table]??[])!==count($ids))throw new DomainException('Ungültiger Tarifbezug.');
        }
        $resources=new TenantOfferResources($this->pdo);
        foreach($refs as $kind=>$ids) {
            $rows=array_map(static fn(int $id):array=>['id'=>$id],array_keys($ids));
            $allowed=$resources->filter($tenant,$kind,$rows);
            if(count($allowed)!==count($ids))throw new DomainException('Kalkulationsgrundlage oder Vorlage ist für diesen Mandanten nicht freigegeben.');
            $this->permitted[$kind]=array_fill_keys(array_column($allowed,'id'),true);
        }
    }
    private function tariffReferences(int $tenant,array $row): void
    {
        foreach(['zone_id'=>'freight_tariff_zones','source_zone_id'=>'freight_tariff_zones','price_row_id'=>'freight_tariff_price_rows','source_price_row_id'=>'freight_tariff_price_rows'] as $key=>$table){
            if(empty($row[$key]))continue;
            $parent=$this->parents[$table][(int)$row[$key]]??0;
            if(!$parent)throw new DomainException('Ungültiger Tarifbezug.');
            $this->requireResource($tenant,'tariff',$parent);
        }
        if(!empty($row['zone_model_id']))$this->requireResource($tenant,'zone_model',(int)$row['zone_model_id']);
    }
    private function mapped(array $map,mixed $id): ?int
    {
        if(!(int)$id)return null;
        return $map[(int)$id]??throw new DomainException('Kalkulationsbezug liegt außerhalb des Ursprungsangebots.');
    }
    public function copy(int $tenant,int $source,int $target,array $blocks,int $actor): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Clone requires a transaction');
        $this->prepareReferences($tenant,$source);
        $access=new TenantOfferAccess($this->pdo);$resources=new TenantOfferResources($this->pdo);
        foreach($this->rows('offer_block_instances',$source) as $row){
            if(!empty($row['tenant_id'])&&(int)$row['tenant_id']!==$tenant)throw new DomainException('Fremde Bausteinzuordnung.');
            if(!empty($row['block_id']))$this->requireResource($tenant,'block',(int)$row['block_id']);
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
                foreach(['tariff_set_id','freight_tariff_set_id','source_tariff_set_id'] as $field)if(!empty($row[$field]))$this->requireResource($tenant,'tariff',(int)$row[$field]);
                // Matrix child rows are copied separately below when their parent is offer-local.
                $this->tariffReferences($tenant,$row);
                $old=(int)$row['id'];$new=$this->insert($table,$row,$actor);
                if($table==='offer_freight_tariff_lines')$lineMap[$old]=$new;
                if($table==='offer_freight_matrices'){$matrixMap[$old]=$new;$this->matrixChildren($old,$new,$actor,$lineMap,$tenant);}
            }
        }
        // 27.11.2026 (Nutzerentscheidung „Ungültiges weglassen“, alle Mandanten): Altzuordnungen ohne Rolle oder mit inaktivem
        // Kontakt werden nicht übernommen (wie im PDF-Weg ignoriert); für übernommene Kontakte bleibt die Mandantenfreigabe Pflicht.
        foreach(TenantOfferPdfPreparation::pdfContactAssignments($this->pdo,$this->rows('offer_contact_assignments',$source)) as $row){$access->contact($tenant,(int)$row['contact_id']);$row['offer_id']=$target;$this->insert('offer_contact_assignments',$row,$actor);}
    }
    private function rewrite(array &$data,array $blocks,TenantOfferResources $resources,int $tenant): void
    {
        foreach($data as $key=>&$value){
            // 27.11.2026 (Nutzerentscheidung „Ungültiges weglassen“): Frühere Kopien verweisen teils auf Bausteine ihres Quellangebots;
            // solche Kind-IDs werden in der neuen Kopie entfernt (PDF ignoriert sie ohnehin). Leere Werte bleiben wie bisher null.
            if(in_array($key,['logistics_child_ids','contact_child_ids'],true)&&is_array($value))$value=array_values(array_map(fn($id)=>$this->mapped($blocks,$id),array_filter($value,static fn($id):bool=>!(int)$id||isset($blocks[(int)$id]))));
            elseif(in_array($key,['block_instance_id','structure_parent_id'],true)&&$value)$value=$this->mapped($blocks,$value);
            elseif(in_array($key,['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id'],true)&&$value)$this->requireResource($tenant,'tariff',(int)$value);
            elseif(is_array($value))$this->rewrite($value,$blocks,$resources,$tenant);
        }unset($value);
    }
    private function matrixChildren(int $source,int $target,int $actor,array $lines,int $tenant): void
    {
        $rowMap=[];
        foreach(['offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table){
            if(!DatabaseSchema::tableExists($this->pdo,$table))continue;
            foreach($this->matrixRows[$table][$source]??[] as $row){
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
