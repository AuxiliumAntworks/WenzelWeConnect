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
        // Same row data as the tenant offer list (user decision 2026-11-04: both offer lists show the same content).
        $owner=\App\Core\DatabaseSchema::cachedHasColumn($this->pdo,'offers','created_by');
        // Decision E2 (26.11.2026): same offer columns as the previous customer list (status details, sales potential).
        $columns='o.tenant_id,'.\App\Services\OfferListRowService::tenantColumns($this->pdo)
            .',c.name AS customer_name,c.main_customer_number,oc.name AS offer_company_name,oc.number_prefix AS offer_company_prefix'
            .($owner?',owner.name AS owner_name,owner.email AS owner_email':',NULL AS owner_name,NULL AS owner_email');
        $joins=' JOIN customers c ON c.id=o.customer_id LEFT JOIN offer_companies oc ON oc.id=o.offer_company_id'.($owner?' LEFT JOIN users owner ON owner.id=o.created_by':'');
        return TenantCustomerScopedList::page($this->pdo,'offers o',$columns,$where,$params,\App\Services\OfferListRowService::tenantOrder($this->pdo),$joins);
    }
}
