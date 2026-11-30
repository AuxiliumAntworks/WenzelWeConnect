<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Validates saved calculation references before copying or preparing tenant PDF data. */
final class TenantOfferCalculationAccess
{
    /**
     * 30.11.2026 (PDF-Laufzeit, alle Mandanten): Je validate()-Aufruf wird jede Tarifzone/Preiszeile und jede bestätigte
     * Ressourcenfreigabe nur einmal gelesen. Gespeichert werden nur Ergebnisse dieses Aufrufs; ein Fehler wirft wie bisher.
     */
    private array $parents=[];
    private array $permitted=[];
    private ?TenantOfferResources $resources=null;

    public function __construct(private readonly PDO $pdo) {}

    public function validate(int $tenant,array $snapshot): void
    {
        $this->parents=[];$this->permitted=[];$this->resources=new TenantOfferResources($this->pdo);
        if ((int)($snapshot['offer']['tenant_id']??0)!==$tenant) { throw new DomainException('Fremder Kalkulationsstand.'); }
        $maps=[];
        foreach(['blocks'=>'offer_block_instances','sections'=>'offer_sections','lines'=>'offer_freight_tariff_lines','matrices'=>'offer_freight_matrices','rows'=>'offer_freight_matrix_rows'] as $kind=>$table){
            $maps[$kind]=array_column($snapshot[$table]??[],null,'id');
        }
        foreach($snapshot as $table=>$rows){
            if($table==='offer'||!is_array($rows))continue;
            foreach($rows as $row){
                if(!empty($row['tenant_id'])&&(int)$row['tenant_id']!==$tenant)throw new DomainException('Fremde Kalkulationszuordnung.');
                foreach(['block_instance_id'=>'blocks','structure_parent_id'=>'blocks','section_id'=>'sections','offer_matrix_id'=>'matrices','offer_matrix_row_id'=>'rows','source_offer_line_id'=>'lines'] as $field=>$kind){
                    if(!empty($row[$field]))$this->local($maps[$kind],$row[$field]);
                }
                if($table==='offer_block_instances'){
                    if(!empty($row['block_id']))$this->requireResource($tenant,'block',(int)$row['block_id']);
                    $json=trim((string)($row['data_json']??''));
                    try{$data=$json===''?[]:json_decode($json,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Beschädigte Bausteindaten.',0,$error);}
                    if(!is_array($data))throw new DomainException('Ungültige Bausteindaten.');
                    $this->jsonReferences($tenant,$data,$maps);
                }
                $tariff=(int)($row['tariff_set_id']??$row['source_tariff_set_id']??0);
                if(!empty($row['offer_matrix_id'])){
                    $matrix=$maps['matrices'][(int)$row['offer_matrix_id']];
                    $tariff=(int)($matrix['source_tariff_set_id']??$tariff);
                }
                $this->tariffReferences($tenant,$row,$tariff);
                if($table==='offer_freight_matrix_cells'){
                    $matrixId=(int)$row['offer_matrix_id'];
                    $matrixRow=$this->local($maps['rows'],$row['offer_matrix_row_id']);
                    if((int)$matrixRow['offer_matrix_id']!==$matrixId)throw new DomainException('Matrixzelle verweist auf eine andere Matrix.');
                    if(!empty($row['source_offer_line_id'])){
                        $line=$maps['lines'][(int)$row['source_offer_line_id']];
                        $matrix=$maps['matrices'][$matrixId];
                        if(!empty($line['block_instance_id'])&&!empty($matrix['block_instance_id'])&&(int)$line['block_instance_id']!==(int)$matrix['block_instance_id'])throw new DomainException('Matrixzelle verweist auf einen anderen Baustein.');
                    }
                }
            }
        }
    }

    private function local(array $map,mixed $id): array
    {
        $value=filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($value===false||!isset($map[$value]))throw new DomainException('Kalkulationsbezug liegt außerhalb des Angebots.');
        return $map[$value];
    }

    private function jsonReferences(int $tenant,array $data,array $maps,int $parentTariff=0): void
    {
        $tariff=$this->referenceId($data['tariff_set_id']??$data['freight_tariff_set_id']??$data['freight_matrix_id']??$data['matrix_id']??$parentTariff);
        $this->tariffReferences($tenant,$data,$tariff);
        foreach($data as $key=>$value){
            if(in_array($key,['logistics_child_ids','contact_child_ids'],true)){
                if(!is_array($value))throw new DomainException('Ungültige Bausteinzuordnung.');
                // 27.11.2026 (Wenzel-Umschaltung, alle Mandanten): Frühere Kopien verweisen teils auf Bausteine ihres Quellangebots.
                // Wie im bisherigen Weg (OfferStructureLayout) werden unbekannte Kind-IDs ignoriert; PDF-Struktur und Duplizieren
                // überspringen bzw. entfernen sie. Sonstige Bausteinbezüge bleiben auf das Angebot beschränkt.
                foreach($value as $id)if(!is_scalar($id)&&$id!==null)throw new DomainException('Ungültige Bausteinzuordnung.');
            }elseif(in_array($key,['block_instance_id','structure_parent_id'],true)&&$value){
                $this->local($maps['blocks'],$value);
            }elseif(is_array($value))$this->jsonReferences($tenant,$value,$maps,$tariff);
        }
    }

    private function referenceId(mixed $value): int
    {
        if($value===null||$value===''||$value===0||$value==='0')return 0;
        $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false)throw new DomainException('Ungültige Tarifreferenz.');
        return $id;
    }

    private function tariffReferences(int $tenant,array $row,int $expected): void
    {
        foreach(['tariff_set_id','freight_tariff_set_id','source_tariff_set_id','freight_matrix_id','matrix_id'] as $field){
            if(!empty($row[$field]))$this->requireResource($tenant,'tariff',$this->referenceId($row[$field]));
        }
        if(!empty($row['zone_model_id']))$this->requireResource($tenant,'zone_model',(int)$row['zone_model_id']);
        $parents=[];
        foreach(['zone_id'=>'freight_tariff_zones','source_zone_id'=>'freight_tariff_zones','price_row_id'=>'freight_tariff_price_rows','source_price_row_id'=>'freight_tariff_price_rows'] as $field=>$table){
            if(empty($row[$field]))continue;
            $id=$this->referenceId($row[$field]);$key=$table.':'.$id;
            if(!isset($this->parents[$key])){
                $query=$this->pdo->prepare('SELECT tariff_set_id FROM '.$table.' WHERE id=?');$query->execute([$id]);
                $this->parents[$key]=(int)$query->fetchColumn();
            }
            $parent=$this->parents[$key];
            if(!$parent||($expected>0&&$expected!==$parent))throw new DomainException('Zone oder Preiszeile gehört nicht zum gewählten Tarif.');
            $this->requireResource($tenant,'tariff',$parent);$parents[$parent]=true;
        }
        if(count($parents)>1)throw new DomainException('Zone und Preiszeile stammen aus verschiedenen Tarifen.');
    }

    /** Nur bestätigte Freigaben werden gemerkt; eine fehlende Freigabe wirft bei jedem Aufruf wie bisher. */
    private function requireResource(int $tenant,string $kind,int $id): void
    {
        $key=$tenant.':'.$kind.':'.$id;
        if(isset($this->permitted[$key]))return;
        ($this->resources??=new TenantOfferResources($this->pdo))->require($tenant,$kind,$id);
        $this->permitted[$key]=true;
    }
}
