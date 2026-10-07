<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;

/** Explicit origin of a lead. Shared customer records never determine its tenant. */
final class LeadTenantOwnership
{
    public function __construct(private readonly PDO $pdo) {}

    /** Legacy records and pre-activation imports belong to Wenzel; active imports require explicit bindings. */
    public function legacyTenant(): int
    {
        $s = $this->pdo->prepare("SELECT id FROM app_tenants WHERE code=?");
        $s->execute(['wenzel']);
        $ids = $s->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) !== 1 || (int)$ids[0] < 1) {
            throw new RuntimeException('Der Bestandsmandant Wenzel ist nicht eindeutig eingerichtet.');
        }
        return (int)$ids[0];
    }

    /** A follow-up inherits the persisted parent, never the browser's current selection. */
    public function fromLead(int $leadId): int
    {
        return $this->fromRecord('leads', $leadId);
    }

    /** Offer comments and sent events inherit the persisted offer. */
    public function fromOffer(int $offerId): int
    {
        return $this->fromRecord('offers', $offerId);
    }

    private function fromRecord(string $table, int $id): int
    {
        if ($id < 1) throw new DomainException('Ungültiger Ursprungsbezug.');
        $s = $this->pdo->prepare('SELECT tenant_id FROM '.$table.' WHERE id=?');
        $s->execute([$id]);
        $tenant = $s->fetchColumn();
        if ($tenant === false || (int)$tenant < 1) {
            throw new DomainException('Der Ursprung besitzt keine eindeutige Mandantenzuordnung.');
        }
        return (int)$tenant;
    }

    /** Read-only counts for a bounded, operator-selected legacy migration. */
    public function inventory(int $throughId): array
    {
        if ($throughId < 0) throw new DomainException('Ungültige Bestandsgrenze.');
        $tenant = $this->legacyTenant();
        $s = $this->pdo->prepare('SELECT COUNT(*) total,COALESCE(SUM(tenant_id IS NULL),0) unassigned,COALESCE(SUM(tenant_id=?),0) wenzel,COALESCE(SUM(tenant_id IS NOT NULL AND tenant_id<>?),0) other_tenants FROM leads WHERE id<=?');
        $s->execute([$tenant,$tenant,$throughId]);
        return ['through_id'=>$throughId,'tenant_id'=>$tenant] + array_map('intval',$s->fetch(PDO::FETCH_ASSOC));
    }

    /**
     * Re-entrant small batches. Update only the new ownership column; preserve all
     * business data and timestamps, including edits committed during migration.
     * No default/null fallback is installed on ordinary reads or new writes.
     */
    public function backfill(int $throughId, int $limit = 100): array
    {
        if ($throughId < 1 || $limit < 1 || $limit > 500) throw new DomainException('Ungültige Bestandsgrenze oder Stapelgröße.');
        if ($this->pdo->inTransaction()) throw new RuntimeException('Die Bestandszuordnung benötigt eine eigene Transaktion.');
        $tenant = $this->legacyTenant();
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare('SELECT id FROM leads WHERE tenant_id IS NULL AND id<=? ORDER BY id LIMIT '.$limit.' FOR UPDATE');
            $s->execute([$throughId]);
            $ids = array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
            if ($ids) {
                $bind = implode(',',array_fill(0,count($ids),'?'));
                $u = $this->pdo->prepare('UPDATE leads SET tenant_id=?,updated_at=updated_at WHERE tenant_id IS NULL AND id IN ('.$bind.')');
                $u->execute([$tenant,...$ids]);
                if ($u->rowCount() !== count($ids)) throw new RuntimeException('Bestandszuordnung konnte nicht vollständig bestätigt werden.');
                $audit = $this->pdo->prepare('INSERT INTO tenant_lead_ownership_audit(lead_id,tenant_id,origin) VALUES(?,?,?)');
                foreach ($ids as $id) $audit->execute([$id,$tenant,'legacy_backfill']);
            }
            $this->pdo->commit();
            return ['assigned'=>count($ids),'last_id'=>$ids ? max($ids) : null,'through_id'=>$throughId,'tenant_id'=>$tenant];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
