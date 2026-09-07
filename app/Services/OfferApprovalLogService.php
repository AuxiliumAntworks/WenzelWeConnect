<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferApprovalLogService
{
    public static function record(PDO $pdo, int $offerId, string $action, ?int $responsibleContactId = null, string $note = '', ?int $actorId = null): void {
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offer_approval_log')) { return; }
            $pdo->prepare('INSERT INTO offer_approval_log (offer_id, action, responsible_contact_id, user_id, note, created_at) VALUES (:offer_id,:action,:responsible_contact_id,:user_id,:note,NOW())')->execute([
                ':offer_id'=>$offerId,
                ':action'=>$action,
                ':responsible_contact_id'=>$responsibleContactId,
                ':user_id'=>$actorId,
                ':note'=>$note,
            ]);
        } catch (Throwable $e) {}
    }
}
