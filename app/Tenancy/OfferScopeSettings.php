<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;
final class OfferScopeSettings
{
    public const MODES=['own'=>'Nur eigene Angebote lesen und bearbeiten','all_read'=>'Alle lesen, nur eigene bearbeiten','all_write'=>'Alle Angebote lesen und bearbeiten'];
    public function __construct(private readonly PDO $pdo) {}
    public function load(int $actor,int $tenant): array
    {
        $authorized=false;
        foreach((new TenantPermissionPage($this->pdo))->contexts($actor) as $context){
            if((int)$context['tenant_id']===$tenant && $context['scope_code']==='offers' && (int)$context['max_access_level']===3){$authorized=true;break;}
        }
        if(!$authorized)throw new DomainException('Keine delegierte Angebotsverwaltung.');
        $stmt=$this->pdo->prepare("SELECT r.id,r.name,s.scope_mode,s.revision,EXISTS(SELECT 1 FROM tenant_user_roles ur WHERE ur.tenant_id=r.tenant_id AND ur.role_id=r.id AND ur.user_id=?) AS own_role
            FROM tenant_roles r JOIN tenant_role_offer_scopes s ON s.tenant_id=r.tenant_id AND s.role_id=r.id
            WHERE r.tenant_id=? AND r.code='sales_external'");$stmt->execute([$actor,$tenant]);$role=$stmt->fetch(PDO::FETCH_ASSOC);
        if(!$role)throw new DomainException('Außendienst-Einstellung fehlt für diesen Mandanten.');
        return ['context'=>$context,'role'=>$role];
    }
    public function save(int $actor,int $tenant,int $revision,string $mode): void
    {
        if(!isset(self::MODES[$mode])||$revision<1)throw new InvalidArgumentException('Ungültige Außendienst-Einstellung.');
        if($this->pdo->inTransaction())throw new \LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $stmt=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$stmt->execute([$tenant]);
            $stmt=$this->pdo->prepare("SELECT a.user_id FROM tenant_permission_administrators a JOIN users u ON u.id=a.user_id AND u.status='active' JOIN user_tenant_memberships m ON m.user_id=a.user_id AND m.tenant_id=a.tenant_id AND m.status='active' JOIN app_tenants t ON t.id=a.tenant_id AND t.access_enabled=1 JOIN tenant_permission_scopes s ON s.tenant_id=a.tenant_id AND s.scope_code=a.scope_code AND s.is_enabled=1 WHERE a.user_id=? AND a.tenant_id=? AND a.scope_code='offers' AND a.max_access_level=3 FOR UPDATE");
            $stmt->execute([$actor,$tenant]);if(!$stmt->fetchColumn())throw new DomainException('Keine delegierte Angebotsverwaltung.');
            $role=$this->load($actor,$tenant)['role'];
            $stmt=$this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE user_id=? AND tenant_id=? AND role_id=? FOR UPDATE');$stmt->execute([$actor,$tenant,$role['id']]);
            if($stmt->fetchColumn())throw new DomainException('Eigener Rollenumfang darf nicht geändert werden.');
            if((int)$role['revision']!==$revision)throw new PermissionConflict('Einstellung wurde zwischenzeitlich geändert. Bitte neu laden.');
            if($role['scope_mode']!==$mode){
                $stmt=$this->pdo->prepare('UPDATE tenant_role_offer_scopes SET scope_mode=?,revision=revision+1 WHERE tenant_id=? AND role_id=?');$stmt->execute([$mode,$tenant,$role['id']]);
                $stmt=$this->pdo->prepare('INSERT INTO tenant_offer_scope_audit (tenant_id,role_id,actor_id,before_mode,after_mode,revision,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))');$stmt->execute([$tenant,$role['id'],$actor,$role['scope_mode'],$mode,$revision+1]);
            }
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
