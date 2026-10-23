<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\AddressMapSnapshotService;
use App\Services\OfferEditLockService;
use App\Services\OfferStatusService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Existing offer map assignment, with tenant ownership, live edit access and atomic audit. */
final class TenantOfferAddressMaps
{
    private readonly TenantAddressMapFiles $files;

    public function __construct(private readonly PDO $pdo, private readonly AddressMapSnapshotService $storage,
        ?TenantAddressMapFiles $files = null)
    {
        $this->files = $files ?? new TenantAddressMapFiles(dirname(__DIR__,2));
    }

    public function assign(int $actor, int $tenant, int $offerId, int $mapId, bool $remove = false,
        ?string $ip = null, ?string $userAgent = null): void
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if (min($actor, $tenant, $offerId, $mapId) < 1) throw new DomainException('Angebot oder Karte nicht gefunden.');
        if ($this->pdo->inTransaction()) throw new LogicException('Kartenzuordnung benötigt eine eigene Transaktion.');
        if (!AddressMapSnapshotService::ready($this->pdo)) throw new DomainException('Bitte zuerst die Datenbankmigration 319 ausführen.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $offer = $access->offer($actor, $tenant, $offerId, 'edit', true);
            $this->requireCustomerRead($actor, $tenant, (int)$offer['customer_id']);
            if (!empty($offer['deleted_at'])) throw new DomainException('Angebot nicht gefunden.');
            // Preserve the existing assign() conditions, including review and sent-edit unlock behavior.
            if (OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft')) || OfferEditLockService::isSentLocked($offer)) {
                throw new DomainException('Das Angebot ist für Änderungen gesperrt.');
            }
            $query = $this->pdo->prepare('SELECT id FROM customer_address_maps WHERE id=? AND tenant_id=? FOR UPDATE');
            $query->execute([$mapId, $tenant]);
            if (!$query->fetchColumn()) throw new DomainException('Gespeicherte Karte nicht gefunden.');
            $map = $this->storage->find($this->pdo, $mapId, true);
            if (!$remove && (int)$offer['customer_id'] !== (int)$map['customer_id']) {
                throw new DomainException('Die Karte gehört zu einem anderen Kunden.');
            }
            $query = $this->pdo->prepare('DELETE FROM offer_address_maps WHERE offer_id=? AND map_id=?');
            $query->execute([$offerId, $mapId]);
            if (!$remove) {
                // Assignment only needs the existing file identity; the PDF capture
                // validates and reads image contents while holding its own row lock.
                if ($this->files->existing($tenant,(string)$map['image_name']) === null) {
                    throw new \RuntimeException('Die gespeicherte Kartendatei fehlt.');
                }
                $query = $this->pdo->prepare('INSERT INTO offer_address_maps (offer_id,map_id,created_by,created_at) VALUES (?,?,?,NOW())');
                $query->execute([$offerId, $mapId, $actor]);
            }
            $this->pdo->prepare('UPDATE offers SET updated_at=NOW() WHERE id=? AND tenant_id=?')->execute([$offerId, $tenant]);
            $access->offer($actor, $tenant, $offerId, 'edit', true);
            $this->requireCustomerRead($actor, $tenant, (int)$offer['customer_id']);
            $query = $this->pdo->prepare('INSERT INTO audit_logs
                (user_id,event_type,entity_type,entity_id,ip_address,user_agent,new_data,created_at)
                VALUES (?,?,"offer",?,?,?,?,NOW())');
            $query->execute([$actor, $remove ? 'offer.address_map.removed' : 'offer.address_map.added',
                (string)$offerId, $ip, $userAgent, json_encode(['map_id'=>$mapId,'tenant_id'=>$tenant], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function requireCustomerRead(int $actor, int $tenant, int $customer): void
    {
        $scope = TenantScopeReadFilter::forUser($actor, $tenant, 'customers');
        $query = $this->pdo->prepare('SELECT c.id FROM customers c WHERE c.id=:map_customer AND '.$scope['where']);
        $query->execute([':map_customer'=>$customer] + $scope['params']);
        if (!$query->fetchColumn()) throw new DomainException('Kunde im Mandanten nicht verfügbar.');
    }
}
