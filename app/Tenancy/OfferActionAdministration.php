<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Effective local grants, separate from drafts; own rights cannot be changed. */
final class OfferActionAdministration
{
    public function __construct(private readonly PDO $pdo) {}
    public function contexts(int $actor): array
    {
        return (new OfferRoleDraftService($this->pdo))->contexts($actor);
    }
    public function load(int $actor,int $tenant,string $type,int $subject): array
    {
        if(!in_array($type,['role','user'],true))throw new InvalidArgumentException('Ungültiger Rechtebezug.');
        $context=null;
        foreach($this->contexts($actor) as $c)if((int)$c['tenant_id']===$tenant)$context=$c;
        if(!$context)throw new DomainException('Keine delegierte Aktionsrechteverwaltung.');
        if($type==='role') {
            $s=$this->pdo->prepare('SELECT r.id,r.name,EXISTS(SELECT 1 FROM tenant_user_roles ur WHERE ur.tenant_id=r.tenant_id AND ur.role_id=r.id AND ur.user_id=?) AS own FROM tenant_roles r WHERE r.tenant_id=? AND r.id=?');
            $s->execute([$actor,$tenant,$subject]);
        } else {
            $s=$this->pdo->prepare("SELECT u.id,u.name,(u.id=?) AS own FROM users u JOIN user_tenant_memberships m ON m.user_id=u.id WHERE m.tenant_id=? AND u.id=? AND m.status='active'");
            $s->execute([$actor,$tenant,$subject]);
        }
        $target=$s->fetch(PDO::FETCH_ASSOC);if(!$target)throw new DomainException('Ziel gehört nicht zum verwalteten Mandanten.');
        $table=$type==='role'?'tenant_role_action_permissions':'tenant_user_action_overrides';
        $column=$type==='role'?'role_id':'user_id';
        $s=$this->pdo->prepare("SELECT action_code,is_allowed FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers'");$s->execute([$tenant,$subject]);
        $values=$s->fetchAll(PDO::FETCH_KEY_PAIR);$decisions=[];$effective=[];
        foreach(OfferActionCatalog::LABELS as $key=>$label) {
            $value=$values['action.offers.'.$key]??null;
            $decisions[$key]=$value===null?'inherit':((int)$value===1?'allow':'deny');
            if($type==='user')$effective[$key]=(new OfferActionPermissionResolver($this->pdo))->resolve($subject,$tenant,'action.offers.'.$key)->permissionGranted;
        }
        $s=$this->pdo->prepare('SELECT id,actor_id,before_decisions,after_decisions,occurred_at FROM tenant_action_permission_audit WHERE tenant_id=? AND subject_type=? AND subject_id=? ORDER BY id DESC LIMIT 20');
        $s->execute([$tenant,$type,$subject]);$history=$s->fetchAll(PDO::FETCH_ASSOC);
        $version=hash('sha256',json_encode($decisions,JSON_THROW_ON_ERROR).':'.($history[0]['id']??0));
        return compact('context','target','decisions','effective','history','version');
    }
    public function save(int $actor,int $tenant,string $type,int $subject,string $expected,array $decisions): void
    {
        $keys=array_keys($decisions);$catalog=array_keys(OfferActionCatalog::LABELS);sort($keys);sort($catalog);
        if($keys!==$catalog || array_filter($decisions,static fn($v)=>!is_string($v)||!in_array($v,['inherit','allow','deny'],true)))throw new InvalidArgumentException('Alle 39 Funktionen müssen gültig angegeben sein.');
        if($this->pdo->inTransaction())throw new \LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);
            $s=$this->pdo->prepare("SELECT a.user_id FROM tenant_permission_administrators a JOIN users u ON u.id=a.user_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active' JOIN app_tenants t ON t.id=a.tenant_id AND t.access_enabled=1 JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1 WHERE a.user_id=? AND a.tenant_id=? AND a.scope_code='offers' AND a.max_access_level=3 FOR UPDATE");
            $s->execute([$actor,$tenant]);if(!$s->fetchColumn())throw new DomainException('Keine delegierte Aktionsrechteverwaltung.');
            // Lock target and assignments before checking self-management.
            if($type==='role') {
                $s=$this->pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=? FOR UPDATE');$s->execute([$tenant,$subject]);
                $s=$this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE tenant_id=? AND role_id=? FOR UPDATE');$s->execute([$tenant,$subject]);$s->fetchAll();
            } elseif($type==='user') {
                $s=$this->pdo->prepare('SELECT user_id FROM user_tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');$s->execute([$tenant,$subject]);$s->fetchAll();
            }
            $panel=$this->load($actor,$tenant,$type,$subject);
            if($panel['target']['own'])throw new DomainException('Eigene Rechte und eigene Rollen sind nicht bearbeitbar.');
            if(!hash_equals($panel['version'],$expected))throw new PermissionConflict('Rechte wurden zwischenzeitlich geändert. Bitte neu laden.');
            if($panel['decisions']===$decisions){$this->pdo->commit();return;}
            $table=$type==='role'?'tenant_role_action_permissions':'tenant_user_action_overrides';$column=$type==='role'?'role_id':'user_id';
            foreach($decisions as $key=>$value) {
                $code='action.offers.'.$key;
                if($value==='inherit') {
                    $s=$this->pdo->prepare("DELETE FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers' AND action_code=?");$s->execute([$tenant,$subject,$code]);
                } else {
                    $s=$this->pdo->prepare("INSERT INTO $table (tenant_id,$column,scope_code,action_code,is_allowed) VALUES (?,?,'offers',?,?) ON DUPLICATE KEY UPDATE is_allowed=VALUES(is_allowed)");$s->execute([$tenant,$subject,$code,(int)($value==='allow')]);
                }
            }
            $s=$this->pdo->prepare('INSERT INTO tenant_action_permission_audit (tenant_id,subject_type,subject_id,actor_id,before_decisions,after_decisions,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))');
            $s->execute([$tenant,$type,$subject,$actor,json_encode($panel['decisions'],JSON_THROW_ON_ERROR),json_encode($decisions,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
