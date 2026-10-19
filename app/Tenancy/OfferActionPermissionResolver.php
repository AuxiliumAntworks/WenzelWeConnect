<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;

/** Live global Sysadmin authority or tenant action grants; availability gates remain mandatory. */
final class OfferActionPermissionResolver
{
    /** Shared row query for permission decisions and tenant-filtered reads. */
    public const DECISION_SQL = "SELECT r.id AS role_id,r.code AS role_code,r.name AS role_name,
                CASE WHEN ".\App\Auth\SysadminAccess::USER_SQL." THEN 3 ELSE dp.access_level END AS data_level,
                CASE WHEN ".\App\Auth\SysadminAccess::USER_SQL." THEN 3 ELSE du.access_level END AS data_override,
                CASE WHEN ".\App\Auth\SysadminAccess::USER_SQL." THEN 1 ELSE ap.is_allowed END AS action_allowed,
                CASE WHEN ".\App\Auth\SysadminAccess::USER_SQL." THEN 1 ELSE ao.is_allowed END AS action_override,
                ".\App\Auth\SysadminAccess::USER_SQL." AS is_sysadmin
            FROM users u JOIN app_tenants t ON t.id=:tenant_id
            LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
            JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code='offers' AND s.is_enabled=1
            JOIN tenant_action_policies policy ON policy.tenant_id=s.tenant_id AND policy.scope_code=s.scope_code AND policy.is_enabled=1
            LEFT JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
            LEFT JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id
            LEFT JOIN tenant_role_permissions dp ON dp.tenant_id=r.tenant_id AND dp.role_id=r.id AND dp.scope_code=s.scope_code
            LEFT JOIN tenant_user_permission_overrides du ON du.tenant_id=m.tenant_id AND du.user_id=m.user_id AND du.scope_code=s.scope_code
            LEFT JOIN tenant_role_action_permissions ap ON ap.tenant_id=r.tenant_id AND ap.role_id=r.id AND ap.scope_code=s.scope_code AND ap.action_code=:role_action
            LEFT JOIN tenant_user_action_overrides ao ON ao.tenant_id=m.tenant_id AND ao.user_id=m.user_id AND ao.scope_code=s.scope_code AND ao.action_code=:user_action
            WHERE u.id=:user_id AND ".TenantAccess::ACTIVE_ACCESS_SQL."
            ORDER BY r.id";

    public function __construct(private readonly PDO $pdo) {}
    public function resolve(int $userId,int $tenantId,string $action): ActionPermissionDecision
    {
        return $this->resolveWithDataScope($userId,$tenantId,$action,false);
    }

    /** Document actions use document data grants; concrete offer access is checked separately. */
    public function resolveDocument(int $userId,int $tenantId,string $action): ActionPermissionDecision
    {
        if ($action!=='action.offers.documents.download') TenantOfferCustomerDocumentActionCatalog::requiredLevel($action);
        return $this->resolveWithDataScope($userId,$tenantId,$action,true);
    }

    /** Compatibility for callers handling documents without an offer. */
    public function resolveUnboundDocument(int $userId,int $tenantId,string $action): ActionPermissionDecision
    {
        return $this->resolveDocument($userId,$tenantId,$action);
    }

    private function resolveWithDataScope(int $userId,int $tenantId,string $action,bool $documentData): ActionPermissionDecision
    {
        $required=OfferActionCatalog::requiredLevel($action);
        $denied=static fn()=>new ActionPermissionDecision($action,false,$required,AccessLevel::None,false,null,[],false,'scope_unavailable');
        if($userId<=0||$tenantId<=0)return $denied();
        // Read data grants, action grants and every activation/membership gate in one snapshot.
        $sql=self::DECISION_SQL;
        if ($documentData) {
            // Action storage and policy remain in the established catalogue. Data access is documents.
            $sql=str_replace(["dp.scope_code=s.scope_code","du.scope_code=s.scope_code"],
                ["dp.scope_code='documents'","du.scope_code='documents'"],$sql);
            $sql=str_replace('WHERE u.id=:user_id',"JOIN tenant_permission_scopes ds ON ds.tenant_id=t.id AND ds.scope_code='documents' AND ds.is_enabled=1 WHERE u.id=:user_id",$sql);
        }
        $stmt=$this->pdo->prepare($sql);
        $stmt->execute(['role_action'=>$action,'user_action'=>$action,'user_id'=>$userId,'tenant_id'=>$tenantId]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(!$rows)return $denied();
        if((bool)$rows[0]['is_sysadmin'])return new ActionPermissionDecision($action,true,$required,AccessLevel::Write,true,null,[],true,'sysadmin');
        $roleLevel=0;$roleDefault=false;$sources=[];
        foreach($rows as $row){
            $roleLevel=max($roleLevel,(int)($row['data_level']??0));
            $roleDefault=$roleDefault||(int)($row['action_allowed']??0)===1;
            if($row['role_id']!==null)$sources[]=['id'=>(int)$row['role_id'],'code'=>$row['role_code'],'name'=>$row['role_name'],
                'dataLevel'=>$row['data_level']===null?null:AccessLevel::from((int)$row['data_level']),
                'actionAllowed'=>$row['action_allowed']===null?null:(bool)$row['action_allowed']];
        }
        $data=AccessLevel::from((int)($rows[0]['data_override']??$roleLevel));
        $override=$rows[0]['action_override']===null?null:(bool)$rows[0]['action_override'];
        $granted=($override??$roleDefault)&&$data->value>=$required->value;
        $reason=$override===false?'personal_denial':(!($override??$roleDefault)?'action_not_granted':($data->value<$required->value?'insufficient_data_level':'permission_granted'));
        return new ActionPermissionDecision($action,true,$required,$data,$roleDefault,$override,$sources,$granted,$reason);
    }
}
