<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Auth\SysadminAccess;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Explicit operator preparation. Additive baseline, no session expiry or maintenance lock. */
final class TenantCustomerDocumentRollout
{
    public function __construct(private readonly PDO $pdo) {}
    /** Counts only: no recipient, document body, token or customer data in operator output. */
    public function inspect(): array
    {
        $ownsSnapshot=!$this->pdo->inTransaction();
        if ($ownsSnapshot) {$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$this->pdo->beginTransaction();}
        try {
            $result=$this->inspectInSnapshot();
            if ($ownsSnapshot) $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {if ($ownsSnapshot && $this->pdo->inTransaction()) $this->pdo->rollBack();throw $error;}
    }

    private function inspectInSnapshot(): array
    {
        TenantCustomerDocumentReadiness::requireSchema($this->pdo);
        $checks=[
            'unknown_tenant'=>'SELECT COUNT(*) FROM customer_documents d LEFT JOIN app_tenants t ON t.id=d.tenant_id WHERE t.id IS NULL',
            'missing_customer'=>'SELECT COUNT(*) FROM customer_documents d LEFT JOIN customers c ON c.id=d.customer_id WHERE c.id IS NULL',
            'invalid_offer'=>'SELECT COUNT(*) FROM customer_documents d LEFT JOIN offers o ON o.id=d.offer_id AND o.tenant_id=d.tenant_id AND o.customer_id=d.customer_id WHERE d.offer_id IS NOT NULL AND o.id IS NULL',
            'invalid_contact'=>'SELECT COUNT(*) FROM customer_documents d LEFT JOIN customer_contacts c ON c.id=d.customer_contact_id AND c.customer_id=d.customer_id WHERE d.customer_contact_id IS NOT NULL AND c.id IS NULL',
            'invalid_attachment'=>'SELECT COUNT(*) FROM customer_document_attachments a LEFT JOIN customer_documents d ON d.id=a.document_id LEFT JOIN customer_documents f ON f.id=a.attachment_document_id WHERE d.id IS NULL OR f.id IS NULL OR f.tenant_id<>d.tenant_id OR f.tenant_id IS NULL OR f.document_type<>"upload"',
            'invalid_company'=>'SELECT COUNT(*) FROM customer_documents d WHERE d.document_type="letter" AND NOT EXISTS(SELECT 1 FROM tenant_offer_resources r JOIN offer_companies c ON c.id=r.resource_id WHERE r.resource_kind="company" AND r.resource_id=d.offer_company_id AND (r.owner_tenant_id=d.tenant_id OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=d.tenant_id)))',
        ];
        $violations=[];
        foreach ($checks as $name=>$sql) $violations[$name]=(int)$this->pdo->query($sql)->fetchColumn();
        $binding=$this->pdo->query('SELECT tenant_id,is_active,is_enabled,activated_at FROM tenant_document_legacy_binding WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:null;
        $missing=0;
        if ($binding) {
            $q=$this->pdo->prepare('SELECT COUNT(*) FROM customer_documents d LEFT JOIN tenant_document_legacy_versions v ON v.document_id=d.id AND v.tenant_id=d.tenant_id WHERE d.tenant_id=? AND v.document_id IS NULL');
            $q->execute([(int)$binding['tenant_id']]);$missing=(int)$q->fetchColumn();
        }
        return ['binding'=>$binding,'documents'=>(int)$this->pdo->query('SELECT COUNT(*) FROM customer_documents')->fetchColumn(),'violations'=>$violations,'missing_baselines'=>$missing,'relations_valid'=>array_sum($violations)===0];
    }
    /** Run only after the complete uploaded package and compatibility checks have been accepted. */
    public function activate(int $actor,int $legacyTenant): void
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Aktivierung benötigt eine eigene Transaktion.');
        if (!TenantWorkspace::enabled()) throw new DomainException('Arbeitsmandanten sind nicht freigegeben.');
        $gate=new TenantCustomerDocumentCutover($this->pdo);$gate->requireIdle();
        try {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $inspection=$this->inspect();
            if (!$inspection['relations_valid']) throw new DomainException('Ungeklärte Dokumentbezüge verhindern die Aktivierung. Statusprüfung ausführen; keine automatische Datenkorrektur.');
            $q=$this->pdo->prepare('SELECT * FROM tenant_document_legacy_binding WHERE id=1 AND tenant_id=? AND is_active=1 FOR UPDATE');$q->execute([$legacyTenant]);$binding=$q->fetch(PDO::FETCH_ASSOC);
            if (!$binding) throw new DomainException('Altformular-Kompatibilität ist nicht vorbereitet.');
            $q=$this->pdo->prepare('SELECT COUNT(*) FROM customer_documents d LEFT JOIN tenant_document_legacy_versions v ON v.document_id=d.id AND v.tenant_id=d.tenant_id WHERE d.tenant_id IS NULL OR (d.tenant_id=? AND v.document_id IS NULL)');$q->execute([$legacyTenant]);
            if ((int)$q->fetchColumn()) throw new PermissionConflict('Zwischenzeitlich neue Dokumente: Vorbereitung fortsetzen.');
            foreach (['tenant_document_deliveries','tenant_document_operations','tenant_document_delivery_resolutions','tenant_document_review_notifications'] as $table) if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,$table)) throw new DomainException('Vollständiges Dokumentpaket fehlt.');
            $this->pdo->exec('UPDATE tenant_document_legacy_binding SET is_enabled=1,activated_at=COALESCE(activated_at,NOW(6)) WHERE id=1');
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.rollout_activated","tenant",?,?,NOW())')->execute([$actor,(string)$legacyTenant,json_encode(['legacy_tenant'=>$legacyTenant],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $error;} finally {$gate->unlock();}
    }

    /** A suspended release remains on the tenant routes; never restore unscoped handlers. */
    public function suspend(int $actor): void
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Abschaltung benötigt eine eigene Transaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
            $binding=$this->pdo->query('SELECT tenant_id,activated_at FROM tenant_document_legacy_binding WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
            if (!$binding || !$binding['activated_at']) throw new DomainException('Dokumentbetrieb wurde noch nicht aktiviert.');
            $this->pdo->exec('UPDATE tenant_document_legacy_binding SET is_enabled=0 WHERE id=1');
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.rollout_suspended","tenant",?,?,NOW())')->execute([$actor,(string)$binding['tenant_id'],json_encode(['tenant_routes_retained'=>true],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $error;}
    }

    public function prepare(int $actor,int $legacyTenant): array
    {
        if ($this->pdo->inTransaction()) throw new LogicException('Rollout benötigt eigene Transaktionen.');
        if (!SysadminAccess::allows($this->pdo,$actor)) throw new DomainException('Aktiver globaler Sysadmin erforderlich.');
        (new TenantAccess($this->pdo))->requireForUser($actor,$legacyTenant);
        // Never assign unknown or foreign records. Ownership/backfill is a distinct migration prerequisite.
        $missing=(int)$this->pdo->query('SELECT COUNT(*) FROM customer_documents WHERE tenant_id IS NULL')->fetchColumn();
        if ($missing) throw new DomainException('Dokumente ohne geklärten Mandanten vorhanden. Zuerst die additive Mandantenzuordnung abschließen.');
        $q=$this->pdo->prepare('SELECT id FROM customer_documents WHERE tenant_id=? ORDER BY id');$q->execute([$legacyTenant]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);$count=0;
        foreach ($ids as $id) {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
            try {
                if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Sysadmin-Berechtigung entzogen.');
                $q=$this->pdo->prepare('SELECT * FROM customer_documents WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([(int)$id,$legacyTenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
                if (!$row) {$this->pdo->commit();continue;}
                $captured=(new TenantCustomerDocumentState($this->pdo))->capture($legacyTenant,(int)($row['offer_id']??0),(int)$id,true);
                $q=$this->pdo->prepare('INSERT IGNORE INTO tenant_document_legacy_versions(document_id,tenant_id,expected_sha256) VALUES(?,?,?)');$q->execute([(int)$id,$legacyTenant,TenantCustomerDocumentState::version($captured)]);$count+=$q->rowCount();
                $this->pdo->commit();
            } catch (Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($this->pdo,$actor,true)) throw new DomainException('Sysadmin-Berechtigung entzogen.');
            $q=$this->pdo->query('SELECT tenant_id FROM tenant_document_legacy_binding WHERE id=1 FOR UPDATE');$old=$q->fetchColumn();
            if ($old!==false && (int)$old!==$legacyTenant) throw new DomainException('Legacy-Mandant ist bereits anders gebunden.');
            $q=$this->pdo->prepare('SELECT COUNT(*) FROM customer_documents d LEFT JOIN tenant_document_legacy_versions v ON v.document_id=d.id AND v.tenant_id=d.tenant_id WHERE d.tenant_id=? AND v.document_id IS NULL');$q->execute([$legacyTenant]);
            if ((int)$q->fetchColumn()) throw new PermissionConflict('Zwischenzeitlich neue Dokumente vorhanden. Vorbereitung fortsetzen.');
            $this->pdo->prepare('INSERT INTO tenant_document_legacy_binding(id,tenant_id,prepared_by,is_active) VALUES(1,?,?,1) ON DUPLICATE KEY UPDATE is_active=1')->execute([$legacyTenant,$actor]);
            $this->pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,"customer_document.compatibility_prepared","tenant",?,?,NOW())')->execute([$actor,(string)$legacyTenant,json_encode(['new_baselines'=>$count],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return ['new_baselines'=>$count,'tenant_id'=>$legacyTenant];
        } catch (Throwable $e) {if ($this->pdo->inTransaction()) $this->pdo->rollBack();throw $e;}
    }
}
