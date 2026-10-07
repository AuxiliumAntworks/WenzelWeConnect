<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

final class OfferDeliveryStatusService
{
    public static function markDelivered(PDO $pdo, int $offerId, ?int $actorId = null, ?int $tenant = null): void {
        if ($tenant !== null && $tenant < 1) { throw new \InvalidArgumentException('Ungültiger Versandmandant.'); }
        if ($tenant !== null && !TenantMailConfiguration::active($pdo) && $tenant !== TenantMailTemplateStore::legacyTenantId($pdo)) {
            throw new \DomainException('Mandantenbezogene Erinnerungseinstellungen sind noch nicht freigeschaltet.');
        }
        $scope = $tenant === null ? '' : ' AND tenant_id='.(int)$tenant;
        $hasDeliveredAt = DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at');
        if ($hasDeliveredAt) {
            $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), delivered_at=COALESCE(delivered_at,NOW()), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id'.$scope)->execute([':uid'=>$actorId, ':id'=>$offerId]);
        } else {
            $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id'.$scope)->execute([':uid'=>$actorId, ':id'=>$offerId]);
        }
        \App\Services\OfferReminderScheduleService::schedule($pdo, $offerId, $tenant);
    }
}
