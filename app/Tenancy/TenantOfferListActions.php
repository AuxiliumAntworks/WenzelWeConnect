<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/**
 * Decision E2 (26.11.2026, package B-II-b customer views): row actions of the shared offer list (PDF, edit, approval)
 * in the tenant path follow the tenant offer rights including the object scope. One query per action for all
 * displayed rows (no per-row query); workflow gates of the target pages stay mandatory.
 */
final class TenantOfferListActions
{
    public const ACTIONS = ['pdf'=>'pdf.open', 'edit'=>'edit', 'approval'=>'approval.view'];

    public function __construct(private readonly PDO $pdo) {}

    /**
     * @param list<int> $offerIds already authorized, displayed offers of the tenant
     * @return array<string,array<int,true>> action key => permitted offer ids
     */
    public function permitted(int $actor, int $tenant, array $offerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $offerIds), static fn(int $id): bool => $id > 0)));
        $result = array_fill_keys(array_keys(self::ACTIONS), []);
        if ($actor < 1 || $tenant < 1 || !$ids) return $result;
        foreach (self::ACTIONS as $key => $action) {
            $code = 'action.offers.'.$action;
            $level = OfferActionCatalog::requiredLevel($code)->value;
            $placeholders = [];
            $params = ['role_action'=>$code, 'user_action'=>$code, 'user_id'=>$actor, 'tenant_id'=>$tenant,
                'object_tenant'=>$tenant, 'required_level'=>$level, 'scope_level'=>$level, 'scope_user'=>$actor];
            foreach ($ids as $index => $id) { $placeholders[] = ':offer_'.$index; $params['offer_'.$index] = $id; }
            $sql = 'SELECT o.id FROM offers o
                JOIN (SELECT 1 AS permitted FROM ('.OfferActionPermissionResolver::DECISION_SQL.') permission_rows
                    HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=:required_level
                    AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1) permission ON permission.permitted=1
                WHERE o.tenant_id=:object_tenant AND o.id IN ('.implode(',', $placeholders).') AND '.OfferObjectScope::SQL;
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) $result[$key][(int)$id] = true;
        }
        return $result;
    }
}
