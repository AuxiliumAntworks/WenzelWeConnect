<?php
declare(strict_types=1);
namespace App\Tenancy;
/** Read scope checked in the same SQL statement as the returned records. */
final class TenantScopeReadFilter
{
    public static function forUser(int $actor,int $tenant,string $scope,string $prefix='',int $minimum=2):array
    {
        if(!in_array($minimum,[2,3],true))throw new \InvalidArgumentException('Invalid access level');
        if(!preg_match('/^[a-z_]*$/D',$prefix))throw new \InvalidArgumentException('Invalid parameter prefix');
        $sql="EXISTS(SELECT 1 FROM users u JOIN app_tenants t ON t.id=:permission_tenant
              LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
              JOIN tenant_workspace_releases wr ON wr.tenant_id=t.id AND wr.is_ready=1
              JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code=:scope AND s.is_enabled=1
              LEFT JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
              LEFT JOIN tenant_role_permissions rp ON rp.tenant_id=ur.tenant_id AND rp.role_id=ur.role_id AND rp.scope_code=s.scope_code
              LEFT JOIN tenant_user_permission_overrides ov ON ov.user_id=m.user_id AND ov.tenant_id=m.tenant_id AND ov.scope_code=s.scope_code
              WHERE u.id=:actor AND ".TenantAccess::ACTIVE_ACCESS_SQL."
              HAVING MAX(".\App\Auth\SysadminAccess::USER_SQL.")=1 OR COALESCE(MAX(ov.access_level),MAX(rp.access_level),0)>=".$minimum.")";
        $params=[':actor'=>$actor,':permission_tenant'=>$tenant,':scope'=>$scope];$mapping=[];$bound=[];
        foreach($params as $key=>$value){$mapping[$key]=':'.$prefix.substr($key,1);$bound[$mapping[$key]]=$value;}
        return ['where'=>strtr($sql,$mapping),'params'=>$bound];
    }

    /**
     * Same rule as forUser(), evaluated for all users in one query (Fachbereich Leads, 25.11.2026): ids of active users with
     * at least $minimum on $scope in $tenant. For selection lists and responsible-user checks without a query per user.
     * @return array<int,true>
     */
    public static function userIds(\PDO $pdo,int $tenant,string $scope,int $minimum=2):array
    {
        if(!in_array($minimum,[2,3],true))throw new \InvalidArgumentException('Invalid access level');
        $s=$pdo->prepare("SELECT u.id FROM users u JOIN app_tenants t ON t.id=:permission_tenant
              LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id
              JOIN tenant_workspace_releases wr ON wr.tenant_id=t.id AND wr.is_ready=1
              JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code=:scope AND s.is_enabled=1
              LEFT JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
              LEFT JOIN tenant_role_permissions rp ON rp.tenant_id=ur.tenant_id AND rp.role_id=ur.role_id AND rp.scope_code=s.scope_code
              LEFT JOIN tenant_user_permission_overrides ov ON ov.user_id=m.user_id AND ov.tenant_id=m.tenant_id AND ov.scope_code=s.scope_code
              WHERE ".TenantAccess::ACTIVE_ACCESS_SQL."
              GROUP BY u.id
              HAVING MAX(".\App\Auth\SysadminAccess::USER_SQL.")=1 OR COALESCE(MAX(ov.access_level),MAX(rp.access_level),0)>=".$minimum);
        $s->execute([':permission_tenant'=>$tenant,':scope'=>$scope]);
        return array_fill_keys(array_map('intval',$s->fetchAll(\PDO::FETCH_COLUMN)),true);
    }
}
