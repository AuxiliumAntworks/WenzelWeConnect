<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;

/** Immutable creator captured in the same transaction as a newly inserted offer.
 * This records provenance only; callers retain all existing authorization checks.
 * Never use the mutable legacy owner (offers.created_by) to backfill old offers.
 */
final class OfferCreatorRegistration
{
    public static function available(PDO $pdo): bool
    {
        // Only a genuinely absent table permits the pre-migration legacy path.
        // A failed metadata query must not silently drop creator registration.
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? "SELECT name FROM sqlite_master WHERE type='table' AND name=:name"
            : 'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:name';
        $query = $pdo->prepare($sql);
        $query->execute([':name'=>'tenant_offer_creators']);
        return $query->fetchColumn() !== false;
    }

    public static function register(PDO $pdo, int $tenantId, int $offerId, int $actorId): void
    {
        if (!$pdo->inTransaction() || min($tenantId, $offerId, $actorId) <= 0) {
            throw new DomainException('Angebotsersteller benötigt einen gültigen Bezug und eine laufende Transaktion.');
        }
        // The parent lock serializes registration even when the mapping does not exist yet.
        $offer = $pdo->prepare('SELECT tenant_id, created_by FROM offers WHERE id=:id FOR UPDATE');
        $offer->execute([':id'=>$offerId]);
        $row = $offer->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['tenant_id'] !== $tenantId) {
            throw new DomainException('Angebotsersteller passt nicht zum Angebotsmandanten.');
        }
        $existing = $pdo->prepare('SELECT user_id FROM tenant_offer_creators WHERE tenant_id=:tenant AND offer_id=:offer FOR UPDATE');
        $existing->execute([':tenant'=>$tenantId, ':offer'=>$offerId]);
        $creator = $existing->fetchColumn();
        if ($creator !== false) {
            if ((int)$creator !== $actorId) {
                throw new DomainException('Der ursprüngliche Angebotsersteller darf nicht geändert werden.');
            }
            return;
        }
        if ((int)$row['created_by'] !== $actorId) {
            throw new DomainException('Angebotsersteller stimmt nicht mit der Neuanlage überein.');
        }
        $pdo->prepare('INSERT INTO tenant_offer_creators (tenant_id, offer_id, user_id) VALUES (:tenant, :offer, :actor)')
            ->execute([':tenant'=>$tenantId, ':offer'=>$offerId, ':actor'=>$actorId]);
    }
}
