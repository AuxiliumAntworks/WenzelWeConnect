<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
/** Metadata preview only. File paths, tokens, contents and access logs are deliberately absent. */
final class TenantCustomerDocuments
{
    public function __construct(private PDO $pdo){}
    public function page(int $actor,int $tenant,int $customer):array
    {
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'documents');
        $offers=OfferReadFilter::forAction($actor,$tenant,'action.offers.view','document_offer_');
        $base="d.tenant_id=:tenant AND d.customer_id=:customer
          AND ".TenantCustomerRelation::belongsToRow('d')."
          AND ".$permission['where'];
        $docWhere=$base." AND d.status<>'revoked'
          AND (d.customer_contact_id IS NULL OR EXISTS(SELECT 1 FROM customer_contacts cc WHERE cc.id=d.customer_contact_id AND cc.customer_id=d.customer_id))
          AND (d.offer_id IS NULL OR EXISTS(SELECT 1 FROM offers o WHERE o.id=d.offer_id AND o.customer_id=d.customer_id AND o.hidden_at IS NULL AND ".implode(' AND ',$offers['where'])."))";
        $params=[':tenant'=>$tenant,':customer'=>$customer]+$permission['params'];
        $docParams=$params+$offers['params'];
        $documents=TenantCustomerScopedList::page($this->pdo,'customer_documents d','d.id,d.title,d.document_type,d.document_date',$docWhere,$docParams,'d.id DESC');
        $maps=TenantCustomerScopedList::page($this->pdo,'customer_address_maps d','d.id,d.title,d.created_at',$base,$params,'d.id DESC');
        return ['count'=>$documents['count']+$maps['count'],'documents'=>$documents['rows'],'maps'=>$maps['rows']];
    }
}
