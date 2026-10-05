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
        $where=TenantTenderTrash::activeSql($this->pdo,'td')." AND td.tenant_id=:tenant AND td.customer_id=:customer
            AND ".TenantCustomerRelation::belongsToRow('td')."
            AND ".$permission['where'];
        $params=[':tenant'=>$tenant,':customer'=>$customer,]+$permission['params'];
        return TenantCustomerScopedList::page($this->pdo,'tenders td','td.id,td.title,td.status_code,td.submission_deadline',$where,$params,'td.id DESC','');
    }
}
