<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
/** Read-only company summary; never loads portal credentials, files or global contact data. */
final class TenantCustomerTenders
{
    public function __construct(private PDO $pdo){}
    public function page(int $actor,int $tenant,int $customer):array
    {
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'tenders');
        $where="td.tenant_id=:tenant AND td.customer_id=:customer
            AND EXISTS(SELECT 1 FROM customer_tenant_relations c WHERE c.customer_id=td.customer_id AND c.tenant_id=td.tenant_id)
            AND ".$permission['where'];
        $params=[':tenant'=>$tenant,':customer'=>$customer,]+$permission['params'];
        $s=$this->pdo->prepare('SELECT COUNT(*) FROM tenders td WHERE '.$where);$s->execute($params);$count=(int)$s->fetchColumn();
        $s=$this->pdo->prepare('SELECT td.id,td.title,td.status_code,td.submission_deadline FROM tenders td WHERE '.$where.' ORDER BY td.id DESC LIMIT 100');
        $s->execute($params);
        return ['count'=>$count,'rows'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }
}
