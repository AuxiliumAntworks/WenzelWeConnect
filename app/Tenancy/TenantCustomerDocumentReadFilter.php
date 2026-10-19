<?php
declare(strict_types=1);
namespace App\Tenancy;
/** Same per-record boundary for overview and embedded customer/offer lists. Alias d denotes documents. */
final class TenantCustomerDocumentReadFilter
{
    public static function forUser(int $actor,int $tenant): array
    {
        $scope=TenantScopeReadFilter::forUser($actor,$tenant,'documents','doc_');
        $customer=TenantScopeReadFilter::forUser($actor,$tenant,'customers','customer_');
        $view=OfferReadFilter::forAction($actor,$tenant,'action.offers.view','view_');
        $documents=OfferReadFilter::forAction($actor,$tenant,'action.offers.documents.view','documents_');
        return ['where'=>['d.tenant_id=:document_tenant',$customer['where'],
            '((d.offer_id IS NULL AND '.$scope['where'].') OR EXISTS(SELECT 1 FROM offers o WHERE o.id=d.offer_id AND o.customer_id=d.customer_id AND o.hidden_at IS NULL AND '.implode(' AND ',[...$view['where'],...$documents['where']]).'))'],
            'params'=>[':document_tenant'=>$tenant]+$scope['params']+$customer['params']+$view['params']+$documents['params']];
    }
}
