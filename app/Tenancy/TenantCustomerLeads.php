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
        return TenantCustomerScopedList::page($this->pdo,'leads l','l.id,l.subject,l.status_code,l.lead_type_code,COALESCE(l.start_at,l.created_at) AS activity_at',$where,$params,'COALESCE(l.start_at,l.created_at) DESC,l.id DESC','');
    }
}
