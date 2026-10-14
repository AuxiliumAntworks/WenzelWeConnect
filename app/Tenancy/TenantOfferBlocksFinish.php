<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferEditLockService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Existing "finish all active blocks" operation with a live tenant/offer boundary. */
final class TenantOfferBlocksFinish
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{status:'saved'|'locked'|'schema',changed:int} */
    public function finish(int $actor, int $tenant, int $offerId, ?string $ip = null, ?string $userAgent = null): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1) {
            throw new InvalidArgumentException('Ungültiges Angebot.');
        }
        if ($this->pdo->inTransaction()) {
            throw new \LogicException('Bausteinabschluss benötigt eine eigene Schreibtransaktion.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $offer = $access->offer($actor, $tenant, $offerId, 'edit', true);
            if (OfferEditLockService::isLocked($offer)) {
                $this->pdo->commit();
                return ['status'=>'locked', 'changed'=>0];
            }
            if (!DatabaseSchema::cachedTableExists($this->pdo, 'offer_block_instances')
                || !DatabaseSchema::hasColumn($this->pdo, 'offer_block_instances', 'edit_status')) {
                $this->pdo->commit();
                return ['status'=>'schema', 'changed'=>0];
            }
            $update = $this->pdo->prepare('UPDATE offer_block_instances obi
                JOIN offers o ON o.id=obi.offer_id
                SET obi.edit_status="complete",obi.updated_by=:actor,obi.updated_at=NOW()
                WHERE o.id=:offer_id AND o.tenant_id=:tenant AND o.hidden_at IS NULL
                  AND obi.is_enabled=1 AND COALESCE(obi.edit_status,"open")<>"complete"');
            $update->execute([':actor'=>$actor, ':offer_id'=>$offerId, ':tenant'=>$tenant]);
            $changed = (int)$update->rowCount();
            $audit = $this->pdo->prepare('INSERT INTO audit_logs
                (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at)
                VALUES (? ,"offer.blocks.finished_all","offer",?,?,?,?,?,NOW())');
            $audit->execute([$actor, (string)$offerId, $ip, $userAgent, null,
                json_encode(['changed'=>$changed,'tenant_id'=>$tenant], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return ['status'=>'saved', 'changed'=>$changed];
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
