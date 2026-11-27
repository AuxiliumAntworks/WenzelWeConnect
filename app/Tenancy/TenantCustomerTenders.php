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
        // Paket B-II-b Kundenansichten, Teilpaket 2 (26.11.2026): same row data and order as the previous customer list;
        // responsible person from the tenant's own tender (processor contact or owner), no portal or file data.
        $available=\App\Core\DatabaseSchema::columns($this->pdo,'tenders');
        $has=static fn(string $column):bool=>isset($available[$column]);
        $contacts=$has('processor_contact_id') && \App\Core\DatabaseSchema::cachedTableExists($this->pdo,'wenzel_contacts');
        $owner=$has('owner_user_id');
        $columns=implode(',',array_map(static fn(string $c):string=>'td.'.$c,array_values(array_filter(['id','title','status_code','priority_code','submission_deadline','owner_user_id','processor_contact_id'],$has))))
            .','.($owner?'owner.name AS owner_name':'NULL AS owner_name').','.($contacts?'pc.name AS processor_name':'NULL AS processor_name');
        $joins=($owner?' LEFT JOIN users owner ON owner.id=td.owner_user_id':'').($contacts?' LEFT JOIN wenzel_contacts pc ON pc.id=td.processor_contact_id':'');
        $order=array_values(array_filter(['submission_deadline','updated_at','created_at'],$has));
        $order=($order?'COALESCE('.implode(',',array_map(static fn(string $c):string=>'td.'.$c,$order)).',0) DESC,':'').'td.id DESC';
        return TenantCustomerScopedList::page($this->pdo,'tenders td',$columns,$where,$params,$order,$joins);
    }
}
