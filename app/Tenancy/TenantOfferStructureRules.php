<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Shared authorized rule projection for offer maintenance and read-only presentation. */
final class TenantOfferStructureRules
{
    public function __construct(private readonly PDO $pdo) {}

    /** Preserve authorized system-default fallbacks, including inactive historic areas, without catalog writes. */
    public function capture(int $tenant): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Offer structure rules require a snapshot transaction.');
        $rows=$this->pdo->query('SELECT id,area_key,label,COALESCE(parent_key,\'\') parent_key,sort_order,numbering_enabled,is_superblock,is_active FROM offer_structure_rules ORDER BY sort_order,id LIMIT 5001')->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>5000)throw new \DomainException('Zu viele Angebotsstrukturregeln.');
        $rows=(new TenantOfferResources($this->pdo))->filter($tenant,'structure_rule',$rows);
        $rows=$this->normalizedRules($rows);
        $defaults=array_column(\App\Services\OfferStructureService::defaultRules(),null,'area_key');
        $rules=[];$seen=[];
        foreach($rows as $row){
            $area=(string)$row['area_key'];
            if($area===''||isset($seen[$area]))throw new \DomainException('Mehrdeutige Angebotsstrukturregeln.');
            $seen[$area]=true;
            // The legacy resolver seeds system defaults, then overlays only active database rules.
            // Ownership is required even for those defaults; missing grants never create fallback grants.
            if(isset($defaults[$area]))$rules[$area]=$defaults[$area];
            if((int)$row['is_active']===1)$rules[$area]=$row;
        }
        return \App\Services\OfferStructureService::canonicalRules($rules);
    }

    /** Same hierarchy/order normalization as the legacy resolver, only in memory and on authorized rows. */
    private function normalizedRules(array $rows): array
    {
        $parents=[];
        foreach($rows as $row)if((int)$row['is_superblock']===1)$parents[(string)$row['area_key']]=true;
        foreach($rows as &$row){
            $parent=(string)$row['parent_key'];
            if($parent!==''&&($parent===(string)$row['area_key']||(int)$row['is_superblock']===1||!isset($parents[$parent])))$row['parent_key']='';
        }
        unset($row);
        $parentKeys=array_values(array_unique(array_column($rows,'parent_key')));sort($parentKeys,SORT_STRING);
        foreach(array_unique(array_merge([''],$parentKeys)) as $parent){
            $base=10;
            if($parent!==''){
                $order=0;
                foreach($rows as $row)if((string)$row['area_key']===$parent){$order=(int)$row['sort_order'];break;}
                $base=max(1,$order)*10+10;
            }
            $indexes=array_keys(array_filter($rows,static fn(array $row):bool=>(string)$row['parent_key']===$parent));
            usort($indexes,static fn(int $a,int $b):int=>((int)$rows[$a]['sort_order']<=>(int)$rows[$b]['sort_order'])?:((int)$rows[$a]['id']<=>(int)$rows[$b]['id']));
            foreach($indexes as $index){$rows[$index]['sort_order']=$base;$base+=10;}
        }
        return $rows;
    }
}
