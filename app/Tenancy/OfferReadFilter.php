<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Composable predicate for trusted offer alias o, including standalone filter-option queries. */
final class OfferReadFilter
{
    public static function forUser(int $user, int $tenant): array
    {
        return self::forAction($user, $tenant, 'action.offers.view');
    }

    /** Prefix separates bound parameters when multiple action gates share one query. */
    public static function forAction(int $user, int $tenant, string $action, string $prefix = ''): array
    {
        if (!preg_match('/^[a-z_]*$/D', $prefix)) { throw new \InvalidArgumentException('Invalid parameter prefix'); }
        $level = OfferActionCatalog::requiredLevel($action)->value;
        $filter = [
            'where'=>[
                'o.tenant_id=:object_tenant',
                'EXISTS (SELECT 1 FROM customer_tenant_relations scope_customer WHERE scope_customer.customer_id=o.customer_id AND scope_customer.tenant_id=o.tenant_id)',
                'EXISTS (SELECT 1 FROM ('.OfferActionPermissionResolver::DECISION_SQL.') permission_rows HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=:required_level AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1)',
                OfferObjectScope::SQL,
            ],
            'params'=>[':user_id'=>$user, ':tenant_id'=>$tenant, ':object_tenant'=>$tenant,
                ':role_action'=>$action, ':user_action'=>$action, ':scope_user'=>$user, ':scope_level'=>$level, ':required_level'=>$level],
        ];
        $mapping=[];$params=[];
        foreach($filter['params'] as $key=>$value) { $mapping[$key]=':'.$prefix.substr($key,1);$params[$mapping[$key]]=$value; }
        return ['where'=>array_map(static fn(string $sql):string=>strtr($sql,$mapping),$filter['where']),'params'=>$params];
    }

    public static function own(int $user): string
    {
        // Integer from authenticated identity, never a SQL/request fragment.
        return '(EXISTS (SELECT 1 FROM tenant_offer_creators mine WHERE mine.tenant_id=o.tenant_id AND mine.offer_id=o.id AND mine.user_id='.$user.') OR EXISTS (SELECT 1 FROM tenant_offer_assignments assigned WHERE assigned.tenant_id=o.tenant_id AND assigned.offer_id=o.id AND assigned.user_id='.$user.'))';
    }
}
