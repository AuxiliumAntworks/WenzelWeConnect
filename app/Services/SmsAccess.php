<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\{Auth,SysadminAccess};
use App\Core\{Database,DatabaseSchema};
use PDO;
use DomainException;

final class SmsAccess
{
    public function __construct(private readonly PDO $pdo) {}
    public static function ready(PDO $pdo): bool
    {
        foreach(['tenant_sms_settings','tenant_sms_permissions','tenant_sms_messages','tenant_sms_audit'] as $table)
            if(!DatabaseSchema::tableExists($pdo,$table))return false;
        return true;
    }
    /** Current reads for mutations; no session-cached authority and no superadmin bypass. */
    public function rights(int $actor,int $tenant,bool $lock=false): array
    {
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('SMS-Zugriffsprüfung benötigt eine Transaktion.');
        $sys=$lock?(SysadminAccess::allows($this->pdo,$actor,true)?'1':'0'):SysadminAccess::USER_SQL;
        $s=$this->pdo->prepare("SELECT t.name,COALESCE(p.can_send,0) can_send,COALESCE(p.view_others,0) view_others,$sys is_sysadmin
            FROM users u JOIN app_tenants t ON t.id=? AND t.access_enabled=1
            LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id
            LEFT JOIN tenant_sms_permissions p ON p.user_id=u.id AND p.tenant_id=t.id
            WHERE u.id=? AND u.status='active' AND ($sys OR m.status='active')".($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$actor]);$r=$s->fetch(PDO::FETCH_ASSOC);
        if(!$r)throw new DomainException('Kein SMS-Zugriff auf diesen Mandanten.');
        return ['name'=>$r['name'],'send'=>(bool)($r['is_sysadmin']||$r['can_send']),
            'others'=>(bool)($r['is_sysadmin']||$r['view_others']),'sysadmin'=>(bool)$r['is_sysadmin']];
    }
    public function requireSend(int $actor,int $tenant,bool $lock=false): array
    {
        $r=$this->rights($actor,$tenant,$lock);
        if(!$r['send'])throw new DomainException('Keine Berechtigung zum SMS-Versand.');
        return $r;
    }
    public function requireAdmin(int $actor,int $tenant,string $permission,bool $lock=false): void
    {
        if(!in_array($permission,['users.manage','settings.manage'],true))throw new \LogicException('Unbekannte SMS-Verwaltung.');
        if($lock&&!$this->pdo->inTransaction())throw new \LogicException('Transaktion erforderlich.');
        if(SysadminAccess::allows($this->pdo,$actor,$lock)){
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);
            if($s->fetchColumn())return;
        }
        $s=$this->pdo->prepare("SELECT u.id FROM users u
            JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? AND m.status='active'
            JOIN app_tenants t ON t.id=m.tenant_id AND t.access_enabled=1
            JOIN user_roles ur ON ur.user_id=u.id JOIN role_permissions rp ON rp.role_id=ur.role_id
            JOIN permissions p ON p.id=rp.permission_id AND p.code=?
            WHERE u.id=? AND u.status='active'".($lock?' FOR UPDATE':''));
        $s->execute([$tenant,$permission,$actor]);
        if(!$s->fetchColumn())throw new DomainException('Keine Verwaltungsberechtigung für SMS dieses Mandanten.');
    }
    public function adminTenants(int $actor,string $permission): array
    {
        $rows=[];
        foreach($this->pdo->query('SELECT id,name FROM app_tenants ORDER BY name')->fetchAll(PDO::FETCH_ASSOC) as $t){
            try{$this->requireAdmin($actor,(int)$t['id'],$permission);$rows[]=$t;}catch(DomainException){}
        }
        return $rows;
    }
    public static function menu(bool $settings=false): bool
    {
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())return false;
            $pdo=Database::optionalPdo();if(!$pdo||!self::ready($pdo))return false;
            $actor=(int)(Auth::user()['id']??0);$a=new self($pdo);
            if($settings)return $a->adminTenants($actor,'settings.manage')!==[];
            $state=(new \App\Tenancy\TenantWorkspace($pdo))->state($actor,$_SESSION);
            if(!$state['current'])return false;
            $r=$a->rights($actor,(int)$state['current']['id']);
            return $r['send']||$r['others']||$a->hasOwnMessages($actor,(int)$state['current']['id']);
        }catch(\Throwable){return false;}
    }
    public function hasOwnMessages(int $actor,int $tenant):bool
    {
        $s=$this->pdo->prepare('SELECT id FROM tenant_sms_messages WHERE tenant_id=? AND actor_id=? LIMIT 1');
        $s->execute([$tenant,$actor]);return (bool)$s->fetchColumn();
    }
}
