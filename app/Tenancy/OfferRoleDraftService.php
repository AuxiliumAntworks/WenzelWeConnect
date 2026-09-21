<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Drafts cannot grant operative permissions. Actor is supplied by the authenticated controller. */
final class OfferRoleDraftService
{
    public function __construct(private readonly PDO $pdo) {}
    public function contexts(int $actor): array
    {
        return array_values(array_filter((new TenantPermissionPage($this->pdo))->contexts($actor),
            static fn(array $c): bool=>$c['scope_code']==='offers' && (int)$c['max_access_level']===3));
    }
    private function authorize(int $actor,int $tenant): array
    {
        foreach($this->contexts($actor) as $context) {
            if((int)$context['tenant_id']===$tenant)return $context;
        }
        throw new DomainException('Keine delegierte Verwaltung für Angebotsrollen.');
    }
    public function load(int $actor,int $tenant,int $roleId=0): array
    {
        $context=$this->authorize($actor,$tenant);
        $stmt=$this->pdo->prepare('SELECT r.id,r.code,r.name,EXISTS(SELECT 1 FROM tenant_user_roles ur WHERE ur.tenant_id=r.tenant_id AND ur.role_id=r.id AND ur.user_id=?) AS own_role FROM tenant_roles r WHERE r.tenant_id=? ORDER BY r.name,r.id');
        $stmt->execute([$actor,$tenant]);$roles=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $role=null;
        foreach($roles as $candidate)if((int)$candidate['id']===$roleId)$role=$candidate;
        if($roleId && !$role)throw new DomainException('Rolle gehört nicht zu diesem Mandanten.');
        $revision=0;$decisions=[];$history=[];
        if($role) {
            $stmt=$this->pdo->prepare('SELECT revision,decisions FROM tenant_role_action_drafts WHERE tenant_id=? AND role_id=?');
            $stmt->execute([$tenant,$roleId]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
            $revision=(int)($row['revision']??0);
            $decisions=$row?json_decode($row['decisions'],true,512,JSON_THROW_ON_ERROR):OfferRoleDraftCatalog::proposed($role['code']);
            $stmt=$this->pdo->prepare('SELECT actor_id,revision,before_decisions,after_decisions,occurred_at FROM tenant_role_action_draft_audit WHERE tenant_id=? AND role_id=? ORDER BY id DESC LIMIT 20');
            $stmt->execute([$tenant,$roleId]);$history=$stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return compact('context','roles','role','revision','decisions','history');
    }
    public function save(int $actor,int $tenant,int $roleId,int $expected,array $decisions): void
    {
        $keys=array_keys($decisions);$catalog=array_keys(OfferRoleDraftCatalog::ACTIONS);sort($keys);sort($catalog);
        if($keys!==$catalog || array_filter($decisions,static fn($v)=>!is_string($v)||!in_array($v,['open','allow','deny'],true))) {
            throw new InvalidArgumentException('Alle 39 Funktionen müssen gültig angegeben sein.');
        }
        if($expected<0)throw new InvalidArgumentException('Ungültiger Versionsstand.');
        if($this->pdo->inTransaction())throw new \LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $stmt=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$stmt->execute([$tenant]);
            // Recheck current membership, delegation and own-role assignment under locks.
            $stmt=$this->pdo->prepare("SELECT a.user_id FROM tenant_permission_administrators a JOIN users u ON u.id=a.user_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active' JOIN app_tenants t ON t.id=a.tenant_id AND t.access_enabled=1 JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1 WHERE a.user_id=? AND a.tenant_id=? AND a.scope_code='offers' AND a.max_access_level=3 FOR UPDATE");
            $stmt->execute([$actor,$tenant]);if(!$stmt->fetchColumn())throw new DomainException('Keine delegierte Verwaltung für Angebotsrollen.');
            $stmt=$this->pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=? FOR UPDATE');$stmt->execute([$tenant,$roleId]);if(!$stmt->fetchColumn())throw new DomainException('Fremde Rolle.');
            $stmt=$this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE tenant_id=? AND role_id=? AND user_id=? FOR UPDATE');$stmt->execute([$tenant,$roleId,$actor]);if($stmt->fetchColumn())throw new DomainException('Eigene Rollenentwürfe sind nicht bearbeitbar.');
            $panel=$this->load($actor,$tenant,$roleId);
            if($panel['revision']!==$expected)throw new PermissionConflict('Entwurf wurde zwischenzeitlich geändert. Bitte neu laden.');
            $before=json_encode($panel['decisions'],JSON_THROW_ON_ERROR);$after=json_encode($decisions,JSON_THROW_ON_ERROR);
            $revision=$expected+1;
            $stmt=$this->pdo->prepare('INSERT INTO tenant_role_action_drafts (tenant_id,role_id,revision,decisions) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE revision=VALUES(revision),decisions=VALUES(decisions)');$stmt->execute([$tenant,$roleId,$revision,$after]);
            $stmt=$this->pdo->prepare('INSERT INTO tenant_role_action_draft_audit (tenant_id,role_id,actor_id,revision,before_decisions,after_decisions,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))');$stmt->execute([$tenant,$roleId,$actor,$revision,$before,$after]);
            $this->pdo->commit();
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e; }
    }
}
