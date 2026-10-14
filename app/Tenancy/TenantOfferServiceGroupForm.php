<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferEditLockService;
use App\Services\OfferServiceGroupLayout;
use App\Services\OfferServiceGroupPolicy;
use App\Services\OfferServiceGroupService;
use DomainException;
use PDO;
use Throwable;

/** Existing dialog data in one authorized, read-only snapshot. */
final class TenantOfferServiceGroupForm
{
    public function __construct(private readonly PDO $pdo) {}

    public function read(int $actor, int $tenant, int $offerId, string $action, array $input): array
    {
        if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Eigene Lesetransaktion erforderlich.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, 'edit');
            if (OfferEditLockService::isLocked($offer)) throw new PermissionConflict('Das Angebot ist für die Bearbeitung gesperrt.');
            if (!OfferServiceGroupPolicy::ready($this->pdo)) throw new PermissionConflict('Leistungsgruppen sind noch nicht aktiviert.');
            $service = new OfferServiceGroupService($this->pdo);
            $rows = $service->rows($offerId);
            $revision = $service::revision($rows);
            $groups = OfferServiceGroupLayout::ordered(array_values(array_filter($rows,
                static fn($r) => OfferServiceGroupPolicy::isGroup($r) && (int)$r['is_enabled'] === 1)));
            $id = (int)($input['group_id'] ?? 0);
            $blockId = (int)($input['block_id'] ?? 0);
            $affected = $id > 0 ? $service::affected($rows, $id) : [];
            $block = null;
            foreach ($rows as $row) if ((int)$row['id'] === $blockId && (int)$row['is_enabled'] === 1) $block = $row;
            $catalog = [];
            foreach ($this->pdo->query('SELECT id,code,service_group_kinds,service_group_terms FROM offer_blocks')->fetchAll(PDO::FETCH_ASSOC) as $library) {
                $catalog[(int)$library['id']] = $library;
            }
            $legacyGroups = array_filter($rows, static fn($r) => !OfferServiceGroupPolicy::isGroup($r)
                && OfferServiceGroupPolicy::code($r) === 'logistics.services' && (int)$r['is_enabled'] === 1);
            if ($action === 'assign') $groups = array_merge($groups, array_values($legacyGroups));
            $this->pdo->commit();
            return compact('offer','offerId','action','revision','groups','rows','id','blockId','affected','block','legacyGroups','catalog');
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
