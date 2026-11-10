<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Tenant of a user, edited together with the user. User decision 09.11.2026: every user belongs to exactly one tenant
 * (separate users for people working for several companies) and the user form sets the role in that tenant.
 * Active global sysadmins keep access to all tenants regardless of this assignment.
 */
final class UserTenantAssignment
{
    public function __construct(private readonly PDO $pdo) {}

    public function installed(): bool
    {
        return DatabaseSchema::tableExists($this->pdo,'user_tenant_preferences');
    }

    public function snapshot(int $user): array
    {
        $lock=$this->pdo->inTransaction()?' FOR UPDATE':'';
        $s=$this->pdo->prepare('SELECT tenant_id,status,revision FROM user_tenant_memberships WHERE user_id=? ORDER BY tenant_id'.$lock);
        $s->execute([$user]);$memberships=$s->fetchAll(PDO::FETCH_ASSOC);
        $s=$this->pdo->prepare('SELECT primary_tenant_id,revision FROM user_tenant_preferences WHERE user_id=?'.$lock);
        $s->execute([$user]);$preference=$s->fetch(PDO::FETCH_ASSOC) ?: ['primary_tenant_id'=>null,'revision'=>0];
        return ['memberships'=>$memberships,'preference'=>$preference];
    }

    public static function version(array $state): string
    {
        return hash('sha256',json_encode($state,JSON_THROW_ON_ERROR));
    }

    public function page(int $actor,int $user): ?array
    {
        if (!$this->installed()) return null;
        try {(new TenantRegistry($this->pdo))->authorize($actor);}
        catch (DomainException) {return null;}
        if ($actor===$user && !SysadminAccess::allows($this->pdo,$actor)) return null;
        $state=$this->snapshot($user);
        $tenants=$this->pdo->query('SELECT id,code,name,access_enabled FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $allowed=array_map(static fn(array $m): int=>(int)$m['tenant_id'],array_values(array_filter($state['memberships'],static fn(array $m): bool=>$m['status']==='active')));
        $primary=(int)($state['preference']['primary_tenant_id'] ?? 0);
        $tenant=in_array($primary,$allowed,true)?$primary:(count($allowed)===1?$allowed[0]:0);
        $roleState=$this->roleState($user);
        $role=0;foreach($roleState as $row)if((int)$row['tenant_id']===$tenant){$role=(int)$row['role_id'];break;}
        $roles=[];
        if (DatabaseSchema::tableExists($this->pdo,'tenant_roles')) foreach($this->pdo->query('SELECT id,tenant_id,name FROM tenant_roles ORDER BY tenant_id,name,id')->fetchAll(PDO::FETCH_ASSOC) as $row) $roles[(int)$row['tenant_id']][]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];
        $names=array_column($tenants,'name','id');
        $others=array_values(array_map(static fn(int $id): string=>(string)($names[$id]??('#'.$id)),array_filter($allowed,static fn(int $id): bool=>$id!==$tenant)));
        return ['tenants'=>$tenants,'allowed'=>$allowed,'primary'=>$primary,'expected'=>self::version($state),
            'tenant'=>$tenant,'role'=>$role,'roles'=>$roles,'role_expected'=>self::version($roleState),'others'=>$others,
            'sysadmin'=>SysadminAccess::allows($this->pdo,$user)];
    }

    /** Tenant roles of the user over all tenants (version basis of the role field). */
    public function roleState(int $user): array
    {
        if (!DatabaseSchema::tableExists($this->pdo,'tenant_user_roles')) return [];
        $lock=$this->pdo->inTransaction()?' FOR UPDATE':'';
        $s=$this->pdo->prepare('SELECT tenant_id,role_id FROM tenant_user_roles WHERE user_id=? ORDER BY tenant_id,role_id'.$lock);
        $s->execute([$user]);
        return array_map(static fn(array $r): array=>['tenant_id'=>(int)$r['tenant_id'],'role_id'=>(int)$r['role_id']],$s->fetchAll(PDO::FETCH_ASSOC));
    }

    public function authorizeWrite(int $actor,int $user): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Benutzerzuordnung benötigt eine Transaktion.');
        (new TenantRegistry($this->pdo))->authorize($actor,true);
        if ($actor===$user && !SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Eigene Mandantenzuordnungen muss ein anderer Mandantenadministrator ändern.');
    }

    /**
     * The caller's user-save transaction owns commit, so role/account changes are atomic. Exactly one active tenant:
     * the chosen tenant becomes active and the login default, every other active membership is disabled (stored
     * roles there stay but have no effect). $role null keeps the stored role (forms opened before 09.11.2026), 0 means
     * not chosen. An active global sysadmin target only gets the login default: no membership or role is created
     * (AGENTS.md, global sysadmin rule) and existing memberships stay unchanged.
     */
    public function assign(int $actor,int $user,string $expected,int $tenant,?int $role,?string $roleExpected): void
    {
        $this->authorizeWrite($actor,$user);
        if ($tenant<1) throw new DomainException('Bitte einen Mandanten auswählen.');
        $s=$this->pdo->prepare('SELECT status FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);$status=$s->fetchColumn();
        if ($status===false) throw new DomainException('Benutzer nicht gefunden.');
        $s=$this->pdo->prepare('SELECT tenant_id FROM user_tenant_memberships WHERE user_id=? FOR UPDATE');$s->execute([$user]);$s->fetchAll();
        $s=$this->pdo->prepare('SELECT user_id FROM user_tenant_preferences WHERE user_id=? FOR UPDATE');$s->execute([$user]);$s->fetchAll();
        $before=$this->snapshot($user);
        if (!hash_equals(self::version($before),$expected)) throw new PermissionConflict('Die Mandantenzuordnung wurde inzwischen geändert. Bitte neu laden.');
        $rolesBefore=$this->roleState($user);
        if ($role!==null && $role>0 && ($roleExpected===null || !hash_equals(self::version($rolesBefore),$roleExpected))) throw new PermissionConflict('Die Rolle im Mandanten wurde inzwischen geändert. Bitte neu laden.');
        $valid=array_map('intval',$this->pdo->query('SELECT id FROM app_tenants ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
        if (!in_array($tenant,$valid,true)) throw new DomainException('Mandant nicht gefunden.');
        if (SysadminAccess::allows($this->pdo,$user,true)) {
            $s=$this->pdo->prepare('INSERT INTO user_tenant_preferences(user_id,primary_tenant_id,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE primary_tenant_id=VALUES(primary_tenant_id),revision=revision+1,updated_at=CURRENT_TIMESTAMP(6)');
            $s->execute([$user,$tenant]);
            $s=$this->pdo->prepare('INSERT INTO tenant_user_assignment_audit(user_id,actor_id,before_values,after_values) VALUES(?,?,?,?)');
            $s->execute([$user,$actor,json_encode($before+['roles'=>$rolesBefore],JSON_THROW_ON_ERROR),json_encode($this->snapshot($user)+['roles'=>$this->roleState($user)],JSON_THROW_ON_ERROR)]);
            return;
        }
        if ($role!==null) {
            if ($role<1) throw new DomainException('Bitte eine Rolle im Mandanten auswählen.');
            $s=$this->pdo->prepare('SELECT id FROM tenant_roles WHERE id=? AND tenant_id=? FOR UPDATE');$s->execute([$role,$tenant]);
            if (!$s->fetchColumn()) throw new DomainException('Die Rolle gehört nicht zum gewählten Mandanten.');
        }
        $old=[];foreach($before['memberships'] as $row)$old[(int)$row['tenant_id']]=$row;
        foreach(array_unique([...array_keys($old),$tenant]) as $id) {
            $next=$id===$tenant?'active':'disabled';
            if (($old[$id]['status']??'unassigned')===$next) continue;
            if ($next==='active' && $status!=='active') throw new DomainException('Gesperrte Benutzer können keine neue aktive Mitgliedschaft erhalten.');
            $revision=(int)($old[$id]['revision']??0)+1;
            $s=$this->pdo->prepare('INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),revision=VALUES(revision)');
            $s->execute([$user,$id,$next,$revision]);
        }
        $s=$this->pdo->prepare('INSERT INTO user_tenant_preferences(user_id,primary_tenant_id,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE primary_tenant_id=VALUES(primary_tenant_id),revision=revision+1,updated_at=CURRENT_TIMESTAMP(6)');
        $s->execute([$user,$tenant]);
        if ($role!==null) {
            $current=array_values(array_map(static fn(array $r): int=>$r['role_id'],array_filter($rolesBefore,static fn(array $r): bool=>$r['tenant_id']===$tenant)));
            if ($current!==[$role]) {
                $this->pdo->prepare('DELETE FROM tenant_user_roles WHERE user_id=? AND tenant_id=?')->execute([$user,$tenant]);
                $this->pdo->prepare('INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(?,?,?)')->execute([$user,$tenant,$role]);
            }
        }
        $s=$this->pdo->prepare('INSERT INTO tenant_user_assignment_audit(user_id,actor_id,before_values,after_values) VALUES(?,?,?,?)');
        $s->execute([$user,$actor,json_encode($before+['roles'=>$rolesBefore],JSON_THROW_ON_ERROR),json_encode($this->snapshot($user)+['roles'=>$this->roleState($user)],JSON_THROW_ON_ERROR)]);
    }

    public function primary(int $user,array $available): int
    {
        if (!$this->installed()) return count($available)===1?(int)$available[0]['id']:0;
        $s=$this->pdo->prepare('SELECT primary_tenant_id FROM user_tenant_preferences WHERE user_id=?');$s->execute([$user]);$primary=(int)$s->fetchColumn();
        foreach($available as $tenant) if((int)$tenant['id']===$primary)return $primary;
        return count($available)===1?(int)$available[0]['id']:0;
    }
}
