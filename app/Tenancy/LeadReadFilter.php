<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Shared row boundary for customer previews and direct lead reads; alias l. */
final class LeadReadFilter
{
    public static function forUser(int $actor, int $tenant): array
    {
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'leads');
        // Separate placeholders because native PDO prepares cannot reuse named parameters.
        $offers=OfferReadFilter::forAction($actor,$tenant,'action.offers.view','linked_offer_');
        $tenders=TenantScopeReadFilter::forUser($actor,$tenant,'tenders','linked_tender_');
        $where="l.tenant_id=:tenant AND l.deleted_at IS NULL
          AND EXISTS(SELECT 1 FROM customer_tenant_relations c WHERE c.customer_id=l.customer_id AND c.tenant_id=l.tenant_id)
          AND (l.customer_contact_id IS NULL OR EXISTS(SELECT 1 FROM customer_contacts cc WHERE cc.id=l.customer_contact_id AND cc.customer_id=l.customer_id))
          AND (l.customer_address_id IS NULL OR EXISTS(SELECT 1 FROM customer_addresses ca WHERE ca.id=l.customer_address_id AND ca.customer_id=l.customer_id))
          AND (l.offer_id IS NULL OR EXISTS(SELECT 1 FROM offers o WHERE o.id=l.offer_id AND o.customer_id=l.customer_id AND o.hidden_at IS NULL AND ".implode(' AND ',$offers['where'])."))
          AND (l.tender_id IS NULL OR EXISTS(SELECT 1 FROM tenders td WHERE td.id=l.tender_id AND td.tenant_id=l.tenant_id AND td.customer_id=l.customer_id AND ".$tenders['where']."))
          AND ".$permission['where'];
        $params=[':tenant'=>$tenant]+$permission['params']+$offers['params']+$tenders['params'];
        return ['where'=>$where, 'params'=>$params];
    }
}
