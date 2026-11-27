<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
final class TenantCustomerLeads
{
    public function __construct(private PDO $pdo){}
    public function page(int $actor,int $tenant,int $customer):array
    {
        $filter=LeadReadFilter::forUser($actor,$tenant);
        $where=$filter['where'].' AND l.customer_id=:customer';
        $params=$filter['params']+[':customer'=>$customer];
        // Paket B-II-b Kundenansichten, Teilpaket 3 (26.11.2026): row data of the previous customer list (type, responsible,
        // times); the offer number needs the protected offer reference and stays empty in this read-only fallback.
        $available=\App\Core\DatabaseSchema::columns($this->pdo,'leads');
        $has=static fn(string $column):bool=>isset($available[$column]);
        $responsible=$has('responsible_user_id');
        $columns=implode(',',array_map(static fn(string $c):string=>'l.'.$c,array_values(array_filter(['id','subject','status_code','lead_type_code','start_at','created_at','responsible_user_id'],$has))))
            .','.($responsible?'u.name AS user_name':'NULL AS user_name').',NULL AS offer_number,COALESCE(l.start_at,l.created_at) AS activity_at';
        return TenantCustomerScopedList::page($this->pdo,'leads l',$columns,$where,$params,'COALESCE(l.start_at,l.created_at) DESC,l.id DESC',$responsible?' LEFT JOIN users u ON u.id=l.responsible_user_id':'');
    }
}
