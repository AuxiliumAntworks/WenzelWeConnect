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
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM leads l WHERE '.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT l.id,l.subject,l.status_code,l.lead_type_code,COALESCE(l.start_at,l.created_at) AS activity_at FROM leads l WHERE '.$where.' ORDER BY COALESCE(l.start_at,l.created_at) DESC,l.id DESC LIMIT 100');
        $s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
}
