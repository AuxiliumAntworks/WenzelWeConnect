<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
/** Explicit registry administrators manage memberships; no legacy role inheritance. */
final class TenantMembershipAdministration
{
    public function __construct(private PDO $pdo) {}
    private function snapshot(int $tenant,int $user):array
    {
        $s=$this->pdo->prepare('SELECT status,revision FROM user_tenant_memberships WHERE tenant_id=? AND user_id=?');$s->execute([$tenant,$user]);
        $m=$s->fetch(PDO::FETCH_ASSOC)?:['status'=>'unassigned','revision'=>0];
        $s=$this->pdo->prepare('SELECT role_id FROM tenant_user_roles WHERE tenant_id=? AND user_id=? ORDER BY role_id');$s->execute([$tenant,$user]);
        return ['status'=>$m['status'],'revision'=>(int)$m['revision'],'roles'=>array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN))];
    }
    public static function version(array $state):string{return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));}
    public function load(int $actor,int $tenant,int $user=0):array
    {
        $registry=new TenantRegistry($this->pdo);$panel=$registry->load($actor,$tenant);
        if(!$tenant)throw new InvalidArgumentException('Bitte einen Mandanten auswählen.');
        $s=$this->pdo->prepare('SELECT id,code,name FROM tenant_roles WHERE tenant_id=? ORDER BY name,id');$s->execute([$tenant]);$panel['roles']=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare("SELECT u.id,u.name,u.username,u.status AS account_status,m.status AS membership_status FROM users u LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? ORDER BY u.name,u.id");$s->execute([$tenant]);$panel['users']=$s->fetchAll(PDO::FETCH_ASSOC);
        $panel['user']=null;$panel['state']=null;$panel['membership_history']=[];$panel['override_count']=0;
        if($user){
            foreach($panel['users'] as $u)if((int)$u['id']===$user)$panel['user']=$u;
            if(!$panel['user'])throw new DomainException('Benutzer nicht gefunden.');
            $panel['state']=$this->snapshot($tenant,$user);
            foreach(['tenant_user_permission_overrides','tenant_user_action_overrides'] as $table){$s=$this->pdo->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=? AND user_id=?");$s->execute([$tenant,$user]);$panel['override_count']+=(int)$s->fetchColumn();}
            $s=$this->pdo->prepare('SELECT actor_id,before_values,after_values,occurred_at FROM tenant_membership_audit WHERE tenant_id=? AND user_id=? ORDER BY id DESC LIMIT 20');$s->execute([$tenant,$user]);$panel['membership_history']=$s->fetchAll(PDO::FETCH_ASSOC);
        }
        $panel['is_sysadmin']=(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor);
        return $panel;
    }
    public function save(int $actor,int $tenant,int $user,string $expected,string $status,array $roles):void
    {
        if(!in_array($status,['active','disabled'],true))throw new InvalidArgumentException('Ungültiger Mitgliedschaftsstatus.');
        if(count($roles)>100)throw new InvalidArgumentException('Zu viele Rollen.');
        foreach($roles as $r)if(!is_int($r)||$r<=0)throw new InvalidArgumentException('Ungültige Rolle.');
        $roles=array_values(array_unique($roles));sort($roles,SORT_NUMERIC);
        $this->pdo->beginTransaction();
        try {
            (new TenantRegistry($this->pdo))->authorize($actor,true);
            if($actor===$user&&!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,true))throw new DomainException('Eigene Mitgliedschaften und Rollen muss ein anderer Mandantenadministrator ändern.');
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new DomainException('Mandant nicht gefunden.');
            $s=$this->pdo->prepare('SELECT status FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);$account=$s->fetchColumn();
            if($account===false)throw new DomainException('Benutzer nicht gefunden.');
            if($status==='active'&&$account!=='active')throw new DomainException('Gesperrte Benutzer können keine aktive Mitgliedschaft erhalten.');
            $s=$this->pdo->prepare('SELECT user_id FROM user_tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');$s->execute([$tenant,$user]);$s->fetchColumn();
            $before=$this->snapshot($tenant,$user);
            if(!hash_equals(self::version($before),$expected))throw new PermissionConflict('Die Zuordnung wurde inzwischen geändert. Bitte neu laden.');
            // Decision 09.11.2026: one tenant per user; a further company needs a separate user. Only a newly activated
            // membership is checked, so role changes of existing members stay possible.
            if($status==='active'&&$before['status']!=='active'){$s=$this->pdo->prepare("SELECT tenant_id FROM user_tenant_memberships WHERE user_id=? AND tenant_id<>? AND status='active' FOR UPDATE");$s->execute([$user,$tenant]);if($s->fetchColumn())throw new DomainException('Ein Benutzer kann nur einem Mandanten zugeordnet sein. Für einen weiteren Mandanten bitte einen eigenen Benutzer anlegen.');}
            $s=$this->pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);$valid=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
            if(array_diff($roles,$valid))throw new DomainException('Rollen müssen zum ausgewählten Mandanten gehören.');
            if($before['status']===$status&&$before['roles']===$roles){$this->pdo->commit();return;}
            $after=['status'=>$status,'revision'=>$before['revision']+1,'roles'=>$roles];
            $s=$this->pdo->prepare('INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),revision=VALUES(revision)');$s->execute([$user,$tenant,$status,$after['revision']]);
            $s=$this->pdo->prepare('DELETE FROM tenant_user_roles WHERE tenant_id=? AND user_id=?');$s->execute([$tenant,$user]);
            $s=$this->pdo->prepare('INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(?,?,?)');foreach($roles as $role)$s->execute([$user,$tenant,$role]);
            $s=$this->pdo->prepare('INSERT INTO tenant_membership_audit(tenant_id,user_id,actor_id,before_values,after_values) VALUES(?,?,?,?,?)');$s->execute([$tenant,$user,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
