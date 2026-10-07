<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

final class OfferDeliveryStatusReference
{
    public static function markDelivered(PDO $pdo, int $offerId, ?int $actorId = null): void {
        $hasDeliveredAt = DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at');
        if ($hasDeliveredAt) {
            $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), delivered_at=COALESCE(delivered_at,NOW()), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>$actorId, ':id'=>$offerId]);
        } else {
            $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>$actorId, ':id'=>$offerId]);
        }
        \App\Services\OfferReminderScheduleService::schedule($pdo, $offerId);
    }
}
