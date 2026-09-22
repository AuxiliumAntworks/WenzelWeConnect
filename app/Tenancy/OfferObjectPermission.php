<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** For an existing offer: permission + object scope. Additional workflow checks remain mandatory. */
final class OfferObjectPermission
{
    public function __construct(private readonly PDO $pdo) {}
    public function permits(int $user,int $tenant,int $offer,string $action): bool
    {
        $level=OfferActionCatalog::requiredLevel($action)->value;
        $sql='SELECT o.id FROM offers o JOIN customers c ON c.id=o.customer_id JOIN customer_tenant_relations cr ON cr.customer_id=c.id AND cr.tenant_id=o.tenant_id
            JOIN (SELECT 1 AS permitted FROM ('.OfferActionPermissionResolver::DECISION_SQL.') permission_rows
                HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=:required_level
                AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1) permission ON permission.permitted=1
            WHERE o.tenant_id=:object_tenant AND o.id=:offer AND '.OfferObjectScope::SQL;
        $stmt=$this->pdo->prepare($sql);$stmt->execute(['role_action'=>$action,'user_action'=>$action,'user_id'=>$user,'tenant_id'=>$tenant,
            'object_tenant'=>$tenant,'offer'=>$offer,'required_level'=>$level,'scope_level'=>$level,'scope_user'=>$user]);
        return (bool)$stmt->fetchColumn();
    }
}
