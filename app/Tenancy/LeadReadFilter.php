<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Lead visibility is independent of access to its linked business records. */
final class LeadReadFilter
{
    public static function forUser(int $actor, int $tenant): array
    {
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'leads');
        $where="l.tenant_id=:tenant AND l.deleted_at IS NULL
          AND ".TenantCustomerRelation::belongsToRow('l')."
          AND (l.customer_contact_id IS NULL OR EXISTS(SELECT 1 FROM customer_contacts cc WHERE cc.id=l.customer_contact_id AND cc.customer_id=l.customer_id))
          AND (l.customer_address_id IS NULL OR EXISTS(SELECT 1 FROM customer_addresses ca WHERE ca.id=l.customer_address_id AND ca.customer_id=l.customer_id))
          AND ".$permission['where'];
        return ['where'=>$where,'params'=>[':tenant'=>$tenant]+$permission['params']];
    }

    /** Correlated expression; never expose an ID that bypasses the linked record's access policy. */
    public static function offerReference(int $actor, int $tenant): array
    {
        $offers=OfferReadFilter::forAction($actor,$tenant,'action.offers.view','linked_offer_');
        return ['sql'=>"CASE WHEN EXISTS(SELECT 1 FROM offers o WHERE o.id=l.offer_id AND o.customer_id=l.customer_id AND o.hidden_at IS NULL AND ".implode(' AND ',$offers['where']).") THEN l.offer_id ELSE NULL END",'params'=>$offers['params']];
    }

    public static function tenderReference(int $actor, int $tenant): array
    {
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','linked_tender_');
        return ['sql'=>"CASE WHEN EXISTS(SELECT 1 FROM tenders td WHERE td.id=l.tender_id AND td.tenant_id=l.tenant_id AND td.customer_id=l.customer_id AND ".$permission['where'].") THEN l.tender_id ELSE NULL END",'params'=>$permission['params']];
    }
}
