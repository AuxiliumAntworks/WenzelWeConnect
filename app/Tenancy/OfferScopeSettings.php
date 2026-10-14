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
        if(!$role)throw new DomainException('Kundenbetreuer-Einstellung fehlt für diesen Mandanten.');
        if(!empty($context['is_sysadmin']))$role['own_role']=0;
        return ['context'=>$context,'role'=>$role];
    }
    public function save(int $actor,int $tenant,int $revision,string $mode): void
    {
        if(!isset(self::MODES[$mode])||$revision<1)throw new InvalidArgumentException('Ungültige Kundenbetreuer-Einstellung.');
        if($this->pdo->inTransaction())throw new \LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $authority=new TenantAdministrationAuthority($this->pdo);
            $authority->requireScope($actor,$tenant,'offers',3);
            $sysadmin=$authority->isSysadmin($actor,true);
            $role=$this->load($actor,$tenant)['role'];
            $stmt=$this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE user_id=? AND tenant_id=? AND role_id=? FOR UPDATE');$stmt->execute([$actor,$tenant,$role['id']]);
            if($stmt->fetchColumn()&&!$sysadmin)throw new DomainException('Eigener Rollenumfang darf nicht geändert werden.');
            if((int)$role['revision']!==$revision)throw new PermissionConflict('Einstellung wurde zwischenzeitlich geändert. Bitte neu laden.');
            if($role['scope_mode']!==$mode){
                $stmt=$this->pdo->prepare('UPDATE tenant_role_offer_scopes SET scope_mode=?,revision=revision+1 WHERE tenant_id=? AND role_id=?');$stmt->execute([$mode,$tenant,$role['id']]);
                $stmt=$this->pdo->prepare('INSERT INTO tenant_offer_scope_audit (tenant_id,role_id,actor_id,before_mode,after_mode,revision,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))');$stmt->execute([$tenant,$role['id'],$actor,$role['scope_mode'],$mode,$revision+1]);
            }
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
