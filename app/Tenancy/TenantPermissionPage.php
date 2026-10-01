<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;
final class TenantPermissionPage
{
    public function __construct(private readonly PDO $pdo) {}
    public function contexts(int $actor): array
    {
        if((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor)) {
            return $this->rows("SELECT t.id AS tenant_id,t.name,c.scope_code,c.is_enabled,3 AS max_access_level,1 AS is_sysadmin
                FROM app_tenants t JOIN (
                    SELECT tenant_id,scope_code,is_enabled FROM tenant_permission_scopes
                    UNION ALL SELECT fallback.id,'offers',0 FROM app_tenants fallback
                    WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=fallback.id AND s.scope_code='offers')
                ) c ON c.tenant_id=t.id ORDER BY t.name,c.scope_code",[]);
        }
        return $this->rows("SELECT t.id AS tenant_id,t.name,s.scope_code,s.is_enabled,a.max_access_level
            FROM tenant_permission_administrators a
            JOIN users u ON u.id=a.user_id AND u.status='active'
            JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active'
            JOIN app_tenants t ON t.id=a.tenant_id AND t.access_enabled=1
            JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1
            WHERE a.user_id=? ORDER BY t.name,s.scope_code",[$actor]);
    }
    public function load(int $actor,int $tenant,string $scope): array
    {
        $context=null;
        foreach ($this->contexts($actor) as $candidate) {
            if ((int)$candidate['tenant_id']===$tenant && $candidate['scope_code']===$scope) { $context=$candidate; break; }
        }
        if (!$context) { throw new DomainException('Keine Verwaltungsberechtigung für diesen Bereich.'); }
        $users=$this->rows("SELECT u.id,u.name,u.username,u.status FROM users u
            JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active'
            ORDER BY u.name,u.id LIMIT 200",[$tenant]);
        $resolver=new TenantPermissionResolver($this->pdo);
        foreach ($users as &$user) { $user['decision']=$resolver->resolve((int)$user['id'],$tenant,$scope); }
        unset($user);
        $roles=$this->rows('SELECT r.id,r.name,p.access_level,
            EXISTS(SELECT 1 FROM tenant_user_roles ur WHERE ur.role_id=r.id AND ur.tenant_id=r.tenant_id AND ur.user_id=?) AS own_role
            FROM tenant_roles r LEFT JOIN tenant_role_permissions p ON p.tenant_id=r.tenant_id AND p.role_id=r.id AND p.scope_code=?
            WHERE r.tenant_id=? ORDER BY r.name,r.id LIMIT 200',[$actor,$scope,$tenant]);
        if(!empty($context['is_sysadmin']))foreach($roles as &$role){$role['own_role']=0;}
        unset($role);
        $approvalPolicyAvailable=in_array($scope,['offers','tenders'],true)&&(new \App\Services\ApprovalRequirementService($this->pdo))->available();
        if($approvalPolicyAvailable){
            $field=\App\Services\ApprovalRequirementService::FIELDS[$scope];
            $policies=$this->rows("SELECT id,$field FROM tenant_roles WHERE tenant_id=?",[$tenant]);
            $policies=array_column($policies,$field,'id');
            foreach($roles as &$role)$role['approval_required']=$policies[$role['id']]??null;unset($role);
        }
        $history=$this->rows('SELECT actor_id,change_type,subject_id,before_level,after_level,occurred_at
            FROM tenant_permission_audit WHERE tenant_id=? AND scope_code=? ORDER BY id DESC LIMIT 50',[$tenant,$scope]);
        return compact('context','users','roles','history','approvalPolicyAvailable');
    }
    private function rows(string $sql,array $params): array
    {
        $s=$this->pdo->prepare($sql);$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
