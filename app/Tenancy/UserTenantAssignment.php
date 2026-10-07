<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Allowed workspaces and a login default, edited together with the user. */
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
        return ['tenants'=>$this->pdo->query('SELECT id,code,name,access_enabled FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'allowed'=>array_map(static fn(array $m): int=>(int)$m['tenant_id'],array_values(array_filter($state['memberships'],static fn(array $m): bool=>$m['status']==='active'))),
            'primary'=>(int)($state['preference']['primary_tenant_id'] ?? 0),'expected'=>self::version($state),
            'sysadmin'=>SysadminAccess::allows($this->pdo,$user)];
    }

    public function authorizeWrite(int $actor,int $user): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Benutzerzuordnung benötigt eine Transaktion.');
        (new TenantRegistry($this->pdo))->authorize($actor,true);
        if ($actor===$user && !SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Eigene Mandantenzuordnungen muss ein anderer Mandantenadministrator ändern.');
    }

    /** The caller's user-save transaction owns commit, so role/account changes are atomic. */
    public function save(int $actor,int $user,string $expected,array $allowed,int $primary): void
    {
        $this->authorizeWrite($actor,$user);
        foreach ($allowed as $id) if (!is_int($id) || $id<1) throw new DomainException('Ungültige Mandantenauswahl.');
        $allowed=array_values(array_unique($allowed));sort($allowed,SORT_NUMERIC);
        $s=$this->pdo->prepare('SELECT status FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);$status=$s->fetchColumn();
        if ($status===false) throw new DomainException('Benutzer nicht gefunden.');
        $s=$this->pdo->prepare('SELECT tenant_id FROM user_tenant_memberships WHERE user_id=? FOR UPDATE');$s->execute([$user]);$s->fetchAll();
        $s=$this->pdo->prepare('SELECT user_id FROM user_tenant_preferences WHERE user_id=? FOR UPDATE');$s->execute([$user]);$s->fetchAll();
        $before=$this->snapshot($user);
        if (!hash_equals(self::version($before),$expected)) throw new PermissionConflict('Die Mandantenzuordnung wurde inzwischen geändert. Bitte neu laden.');
        $valid=array_map('intval',$this->pdo->query('SELECT id FROM app_tenants ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
        if (array_diff($allowed,$valid) || ($primary && !in_array($primary,$valid,true))) throw new DomainException('Mandant nicht gefunden.');
        $sysadmin=SysadminAccess::allows($this->pdo,$user,true);
        if (!$sysadmin && $primary && !in_array($primary,$allowed,true)) throw new DomainException('Der Hauptmandant muss zu den zulässigen Mandanten gehören.');
        if (($allowed || $sysadmin) && !$primary) throw new DomainException('Bitte einen Hauptmandanten auswählen.');
        $old=[];foreach($before['memberships'] as $row)$old[(int)$row['tenant_id']]=$row;
        foreach(array_unique([...array_keys($old),...$allowed]) as $tenant) {
            $next=in_array($tenant,$allowed,true)?'active':'disabled';
            if (($old[$tenant]['status']??'unassigned')===$next) continue;
            if ($next==='active' && $status!=='active') throw new DomainException('Gesperrte Benutzer können keine neue aktive Mitgliedschaft erhalten.');
            $revision=(int)($old[$tenant]['revision']??0)+1;
            $s=$this->pdo->prepare('INSERT INTO user_tenant_memberships(user_id,tenant_id,status,revision) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),revision=VALUES(revision)');
            $s->execute([$user,$tenant,$next,$revision]);
            // Existing per-tenant roles and overrides remain stored; disabled membership
            // suspends their effect. No rights are copied from another tenant.
        }
        $s=$this->pdo->prepare('INSERT INTO user_tenant_preferences(user_id,primary_tenant_id,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE primary_tenant_id=VALUES(primary_tenant_id),revision=revision+1,updated_at=CURRENT_TIMESTAMP(6)');
        $s->execute([$user,$primary?:null]);
        $s=$this->pdo->prepare('INSERT INTO tenant_user_assignment_audit(user_id,actor_id,before_values,after_values) VALUES(?,?,?,?)');
        $s->execute([$user,$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($this->snapshot($user),JSON_THROW_ON_ERROR)]);
    }

    public function primary(int $user,array $available): int
    {
        if (!$this->installed()) return count($available)===1?(int)$available[0]['id']:0;
        $s=$this->pdo->prepare('SELECT primary_tenant_id FROM user_tenant_preferences WHERE user_id=?');$s->execute([$user]);$primary=(int)$s->fetchColumn();
        foreach($available as $tenant) if((int)$tenant['id']===$primary)return $primary;
        return count($available)===1?(int)$available[0]['id']:0;
    }
}
