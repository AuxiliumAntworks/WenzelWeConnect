<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Composable predicate for trusted offer alias o, including standalone filter-option queries. */
final class OfferReadFilter
{
    public static function forUser(int $user, int $tenant): array
    {
        return [
            'where'=>[
                'o.tenant_id=:object_tenant',
                'EXISTS (SELECT 1 FROM customers scope_customer WHERE scope_customer.id=o.customer_id AND scope_customer.tenant_id=o.tenant_id)',
                'EXISTS (SELECT 1 FROM ('.OfferActionPermissionResolver::DECISION_SQL.') permission_rows HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=2 AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1)',
                OfferObjectScope::SQL,
            ],
            'params'=>[':user_id'=>$user, ':tenant_id'=>$tenant, ':object_tenant'=>$tenant,
                ':role_action'=>'action.offers.view', ':user_action'=>'action.offers.view', ':scope_user'=>$user, ':scope_level'=>2],
        ];
    }

    public static function own(int $user): string
    {
        // Integer from authenticated identity, never a SQL/request fragment.
        return '(EXISTS (SELECT 1 FROM tenant_offer_creators mine WHERE mine.tenant_id=o.tenant_id AND mine.offer_id=o.id AND mine.user_id='.$user.') OR EXISTS (SELECT 1 FROM tenant_offer_assignments assigned WHERE assigned.tenant_id=o.tenant_id AND assigned.offer_id=o.id AND assigned.user_id='.$user.'))';
    }
}
