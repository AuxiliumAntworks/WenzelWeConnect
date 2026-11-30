<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Captures referenced catalog rows inside the authorized PDF preparation transaction. */
final class TenantOfferPdfCatalogs
{
    private const REFERENCES=[
        'block_id'=>'block','tariff_set_id'=>'tariff','freight_tariff_set_id'=>'tariff',
        'source_tariff_set_id'=>'tariff','freight_matrix_id'=>'tariff','matrix_id'=>'tariff',
        'zone_model_id'=>'zone_model','auto_text_template_id'=>'text_template',
    ];
    public function __construct(private readonly PDO $pdo) {}

    public function capture(int $tenant,array $snapshot): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Catalog capture requires snapshot transaction');
        if((int)$snapshot['offer']['tenant_id']!==$tenant)throw new DomainException('Fremder Angebotsstand.');
        $queue=[];$seen=[];$result=[];$parents=[];
        $add=static function(string $kind,mixed $value)use(&$queue,&$seen):void{
            if($value===null||$value===''||$value===0||$value==='0')return;
            $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false)throw new DomainException('Ungültige Katalogreferenz.');
            $key=$kind.':'.$id;
            if(isset($seen[$key]))return;
            if(count($seen)>=2048)throw new DomainException('Zu viele Katalogbezüge für einen PDF-Stand.');
            $seen[$key]=true;$queue[]=[$kind,$id];
        };
        $scan=function(array $values)use(&$scan,$add,&$parents):void{
            foreach($values as $key=>$value){
                if(isset(self::REFERENCES[$key])){$add(self::REFERENCES[$key],$value);continue;}
                $childTable=match($key){'zone_id','source_zone_id'=>'freight_tariff_zones','price_row_id','source_price_row_id'=>'freight_tariff_price_rows',default=>null};
                if($childTable!==null&&$value!==null&&$value!==''&&$value!==0&&$value!=='0'){
                    $childId=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                    if($childId===false)throw new DomainException('Ungültiger Tarifbestandteil.');
                    // 30.11.2026 (PDF-Laufzeit, alle Mandanten): jede Zone/Preiszeile je Erfassung nur einmal lesen.
                    $parentKey=$childTable.':'.$childId;
                    if(!array_key_exists($parentKey,$parents)){
                        $query=$this->pdo->prepare('SELECT tariff_set_id FROM '.$childTable.' WHERE id=?');$query->execute([$childId]);
                        $parents[$parentKey]=$query->fetchColumn();
                    }
                    $parent=$parents[$parentKey];if($parent===false)throw new DomainException('Tarifbestandteil fehlt.');
                    $add('tariff',$parent);continue;
                }
                if(is_array($value)){$scan($value);continue;}
                if(is_string($key)&&str_ends_with($key,'_json')&&$value!==null&&$value!==''){
                    try{$decoded=json_decode((string)$value,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Beschädigte JSON-Katalogdaten.',0,$error);}
                    if(!is_array($decoded))throw new DomainException('Ungültige JSON-Katalogdaten.');
                    $scan($decoded);
                }
            }
        };
        $offer=$snapshot['offer'];
        $add('template',$offer['template_id']??null);
        // Company presentation is captured separately with a field whitelist, never arbitrary file paths.
        foreach($snapshot as $table=>$rows)if($table!=='offer'&&is_array($rows))foreach($rows as $row)$scan($row);
        $resources=new TenantOfferResources($this->pdo);
        for($cursor=0;$cursor<count($queue);$cursor++){
            [$kind,$id]=$queue[$cursor];
            $resources->require($tenant,$kind,$id);
            $table=TenantOfferResources::TABLES[$kind];
            $query=$this->pdo->prepare('SELECT * FROM '.$table.' WHERE id=?');$query->execute([$id]);
            $row=$query->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Katalogstand nicht verfügbar.');
            // An additive NULL profile must not change historical PDF input fingerprints.
            if($kind==='template' && empty($row['pdf_layout_key']))unset($row['pdf_layout_key']);
            if($kind==='template' && ($row['pdf_cover_intro_mode']??null)===null)unset($row['pdf_cover_intro_mode']);
            if($kind==='template' && ($row['pdf_cover_layout_json']??null)===null)unset($row['pdf_cover_layout_json']);
            if($kind==='template' && ($row['pdf_intro_layout_json']??null)===null)unset($row['pdf_intro_layout_json']);
            if($kind==='template' && ($row['pdf_company_section_enabled']??null)===null)unset($row['pdf_company_section_enabled']);
            if($kind==='template' && ($row['pdf_contact_defaults_json']??null)===null)unset($row['pdf_contact_defaults_json']);
            if($kind==='template' && ($row['pdf_sales_order_mail_position']??null)===null)unset($row['pdf_sales_order_mail_position']);
            if($kind==='template' && ($row['pdf_sales_order_mail_default']??null)===null)unset($row['pdf_sales_order_mail_default']);
            if($kind==='template' && ($row['pdf_contact_blocks_mode']??null)===null)unset($row['pdf_contact_blocks_mode']);
            if($kind==='template' && ($row['pdf_interleaf_title_size_pt']??null)===null)unset($row['pdf_interleaf_title_size_pt']);
            $result[$kind][$id]=$row;$scan($row);
            if($kind==='tariff'){
                $children=[];
                foreach(['zones'=>'freight_tariff_zones','price_rows'=>'freight_tariff_price_rows','prices'=>'freight_tariff_prices'] as $label=>$childTable){
                    $query=$this->pdo->prepare('SELECT * FROM '.$childTable.' WHERE tariff_set_id=? ORDER BY id LIMIT 50001');$query->execute([$id]);
                    $rows=$query->fetchAll(PDO::FETCH_ASSOC);
                    if(count($rows)>50000)throw new DomainException('Tarifkatalog überschreitet die PDF-Standgrenze.');
                    $children[$label]=array_column($rows,null,'id');
                }
                foreach($children['prices'] as $price){
                    if(!isset($children['zones'][(int)$price['zone_id']],$children['price_rows'][(int)$price['price_row_id']]))throw new DomainException('Tarifpreis verweist auf eine fremde Zone oder Preiszeile.');
                }
                $result['tariff_children'][$id]=$children;
            }
        }
        ksort($result);foreach($result as &$rows)ksort($rows,SORT_NUMERIC);unset($rows);
        return $result;
    }
}
