<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/** Explicit document grants; the existing 39-action editor and role defaults remain separate. */
final class TenantOfferCustomerDocumentAdministration
{
    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return \App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_document_action_permission_audit');
    }

    public function contexts(int $actor): array
    {
        return (new OfferActionAdministration($this->pdo))->contexts($actor);
    }

    public function load(int $actor,int $tenant,string $type,int $subject): array
    {
        self::target($actor,$tenant,$type,$subject);
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Lesemomentaufnahme erforderlich.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $panel=$this->panel($actor,$tenant,$type,$subject);
            $this->pdo->commit();
            return $panel;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function save(int $actor,int $tenant,string $type,int $subject,string $expected,array $decisions): void
    {
        self::target($actor,$tenant,$type,$subject);
        $keys=array_keys($decisions);$catalog=array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS);
        sort($keys);sort($catalog);
        $legacy=$keys===array_values(array_diff($catalog,['documents.delivery.reconcile']));
        if ($keys!==$catalog && !$legacy || array_filter($decisions,static fn($value)=>!is_string($value)||!in_array($value,['inherit','allow','deny'],true))) {
            throw new InvalidArgumentException('Alle Dokumentfunktionen müssen gültig angegeben sein.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D',$expected)) throw new InvalidArgumentException('Ungültiger Versionsstand.');

        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $authority=new TenantAdministrationAuthority($this->pdo);
            $authority->requireScope($actor,$tenant,'offers',3);
            $sysadmin=$authority->isSysadmin($actor,true);
            if ($type==='role') {
                $s=$this->pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=? FOR UPDATE');
                $s->execute([$tenant,$subject]);
                if (!$s->fetchColumn()) throw new DomainException('Fremde Rolle.');
                $s=$this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE tenant_id=? AND role_id=? FOR UPDATE');
            } else {
                $s=$this->pdo->prepare('SELECT user_id FROM user_tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');
            }
            $s->execute([$tenant,$subject]);$s->fetchAll();
            $panel=$this->panel($actor,$tenant,$type,$subject);
            if ($panel['target']['own']) throw new DomainException('Eigene Rechte und eigene Rollen sind nicht bearbeitbar.');
            $expectedCurrent=$panel['version'];
            if ($legacy) {
                $oldDecisions=$panel['decisions'];unset($oldDecisions['documents.delivery.reconcile']);
                $expectedCurrent=hash('sha256',json_encode($oldDecisions,JSON_THROW_ON_ERROR).':'.($panel['history'][0]['id']??0));
                $decisions['documents.delivery.reconcile']=$panel['decisions']['documents.delivery.reconcile'];
            }
            $decisions=array_replace(array_fill_keys(array_keys(TenantOfferCustomerDocumentActionCatalog::LABELS),'inherit'),$decisions);
            if (!hash_equals($expectedCurrent,$expected)) throw new PermissionConflict('Dokumentrechte wurden zwischenzeitlich geändert. Bitte neu laden.');
            if ($panel['decisions']===$decisions) {$this->pdo->commit();return;}
            if ($sysadmin) {
                $s=$this->pdo->prepare("INSERT INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)");
                $s->execute([$tenant]);
            }
            [$table,$column]=self::storage($type);
            foreach ($decisions as $key=>$value) {
                $code='action.offers.'.$key;
                if ($value==='inherit') {
                    $s=$this->pdo->prepare("DELETE FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers' AND action_code=?");
                    $s->execute([$tenant,$subject,$code]);
                } else {
                    $s=$this->pdo->prepare("INSERT INTO $table (tenant_id,$column,scope_code,action_code,is_allowed) VALUES (?,?,'offers',?,?) ON DUPLICATE KEY UPDATE is_allowed=VALUES(is_allowed)");
                    $s->execute([$tenant,$subject,$code,(int)($value==='allow')]);
                }
            }
            $s=$this->pdo->prepare('INSERT INTO tenant_document_action_permission_audit (tenant_id,subject_type,subject_id,actor_id,before_decisions,after_decisions,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))');
            $s->execute([$tenant,$type,$subject,$actor,json_encode($panel['decisions'],JSON_THROW_ON_ERROR),json_encode($decisions,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function panel(int $actor,int $tenant,string $type,int $subject): array
    {
        // Reuse current delegation, tenant membership and self-management rules without changing the legacy editor.
        $base=(new OfferActionAdministration($this->pdo))->load($actor,$tenant,$type,$subject);
        [$table,$column]=self::storage($type);
        $s=$this->pdo->prepare("SELECT action_code,is_allowed FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers'");
        $s->execute([$tenant,$subject]);$values=$s->fetchAll(PDO::FETCH_KEY_PAIR);
        $decisions=[];$effective=[];$resolver=new OfferActionPermissionResolver($this->pdo);
        foreach (TenantOfferCustomerDocumentActionCatalog::LABELS as $key=>$label) {
            $value=$values['action.offers.'.$key]??null;
            $decisions[$key]=$value===null?'inherit':((int)$value===1?'allow':'deny');
            if ($type==='user') $effective[$key]=$resolver->resolve($subject,$tenant,'action.offers.'.$key)->permissionGranted;
        }
        $s=$this->pdo->prepare('SELECT id,actor_id,before_decisions,after_decisions,occurred_at FROM tenant_document_action_permission_audit WHERE tenant_id=? AND subject_type=? AND subject_id=? ORDER BY id DESC LIMIT 20');
        $s->execute([$tenant,$type,$subject]);$history=$s->fetchAll(PDO::FETCH_ASSOC);
        $version=hash('sha256',json_encode($decisions,JSON_THROW_ON_ERROR).':'.($history[0]['id']??0));
        return ['context'=>$base['context'],'target'=>$base['target']]+compact('decisions','effective','history','version');
    }

    private static function target(int $actor,int $tenant,string $type,int $subject): void
    {
        if (min($actor,$tenant,$subject)<1 || !in_array($type,['role','user'],true)) throw new InvalidArgumentException('Ungültiger Dokumentrechtebezug.');
    }

    private static function storage(string $type): array
    {
        return $type==='role'?['tenant_role_action_permissions','role_id']:['tenant_user_action_overrides','user_id'];
    }
}
