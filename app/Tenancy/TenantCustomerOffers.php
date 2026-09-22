<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
/** Company membership does not grant access to its offers. */
final class TenantCustomerOffers
{
    public function __construct(private PDO $pdo){}
    public function page(int $actor,int $tenant,int $customer):array
    {
        (new TenantAccess($this->pdo))->requireForUser($actor,$tenant);
        $filter=OfferReadFilter::forUser($actor,$tenant);
        $where=implode(' AND ',$filter['where']).' AND o.customer_id=:customer AND o.hidden_at IS NULL';
        $params=$filter['params']+[':customer'=>$customer];
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM offers o WHERE '.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT o.id,o.tenant_id,o.offer_number,o.title,o.status,o.project_name,o.offer_date,o.valid_until,
            o.offer_company_id,oc.name AS offer_company_name,oc.number_prefix AS offer_company_prefix,
            NULL AS owner_name,NULL AS owner_email
            FROM offers o LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id
            WHERE '.$where.' ORDER BY o.id DESC LIMIT 100');
        $s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
}
