<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Shared identities; optional tenant data supplies defaults and explicit operational restrictions. */
final class TenantCustomerSearch
{
    public function __construct(private PDO $pdo) {}
    public function search(int $tenant,string $query,?int $id=null,int $exclude=0,bool $enforceOperationalStatus=true): array
    {
        // TL-Matchcode durchsuchbar, sobald die Spalte existiert (Nutzerauftrag 19.11.2026, Migration 525).
        ['where'=>$where,'params'=>$params]=self::criteria($tenant,$query,$id,$exclude,$enforceOperationalStatus,matchCode:\App\Core\DatabaseSchema::cachedHasColumn($this->pdo,'customers','tl_match_code'));
        $s=$this->pdo->prepare('SELECT c.id,c.name,c.main_customer_number AS number,c.city,c.zip,c.street,c.country_code,c.address_quality_status,c.address_quality_reason,c.address_quality_source,cr.default_processor_contact_id,cr.default_sales_contact_id FROM customers c LEFT JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=:tenant WHERE '.implode(' AND ',$where).' ORDER BY c.name,c.id LIMIT 20');
        $s->execute($params);$items=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($items as &$item){
            $item['id']=(int)$item['id'];$item['default_processor_contact_id']=(int)$item['default_processor_contact_id'];$item['default_sales_contact_id']=(int)$item['default_sales_contact_id'];
            $item['place']=trim(($item['zip']??'').' '.($item['city']??''));$item['display']=$item['name'];
            $item['subline']=implode(' · ',array_filter([$item['number'],$item['place']]));$item['internal_note']='';
            $item['address_quality_warning']=$item['address_quality_status']?'ACHTUNG Adresse prüfen: '.($item['address_quality_reason']??''):'';
        }
        return $items;
    }
    /** SQL criteria shared by operational pickers; callers add their action filter in the same query. */
    public static function criteria(int $tenant,string $query,?int $id=null,int $exclude=0,bool $enforceOperationalStatus=true,bool $excludeBlocked=true,bool $tokenize=true,bool $matchCode=false): array
    {
        if(mb_strlen($query)>200)throw new \InvalidArgumentException('Suchtext zu lang.');
        $where=['(cr.status IS NULL OR cr.status<>\'archived\')'];$params=[':tenant'=>$tenant];
        if($id!==null){$where=['c.id=:id'];$params[':id']=$id;}
        if($enforceOperationalStatus)$where[]="COALESCE(cr.status,'active') NOT IN ('archived'".($excludeBlocked?",'blocked'":"").")";
        if($exclude>0){$where[]='c.id<>:exclude';$params[':exclude']=$exclude;}
        foreach(($tokenize?(preg_split('/[\s,]+/u',trim($query),-1,PREG_SPLIT_NO_EMPTY)?:[]):[trim($query)]) as $i=>$term) {
            $parts=[];$needle='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            foreach(array_merge(['name','main_customer_number','city','zip','uid_number','email'],$matchCode?['tl_match_code']:[]) as $field){$key=':q_'.$field.'_'.$i;$parts[]="c.$field LIKE $key ESCAPE '!'";$params[$key]=$needle;}
            $where[]='('.implode(' OR ',$parts).')';
        }
        return ['where'=>$where,'params'=>$params];
    }

}
