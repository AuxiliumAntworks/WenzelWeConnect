<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\LegacyOfferAccess;
use PDO;

/** Preserve the source version's explicit dispatcher and warehouse (Lagerverwaltung) selection, not current defaults. */
final class OfferDispatcherCloneService
{
    public static function copy(PDO $pdo, int $sourceId, int $targetId): void
    {
        LegacyOfferAccess::requireLegacy();
        if (!$pdo->inTransaction() || $sourceId <= 0 || $targetId <= 0 || $sourceId === $targetId) {
            throw new \LogicException('Dispatcher copy requires a distinct new offer within the clone transaction.');
        }
        if (!DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) { return; }
        $available = DatabaseSchema::columns($pdo, 'offer_contact_assignments');
        $columns = ['offer_id', 'contact_id', 'assignment_role'];
        $values = [':target_offer_id', 'contact_id', 'assignment_role'];
        foreach (['department_id', 'sort_order', 'show_on_offer', 'show_on_pdf'] as $column) {
            if (isset($available[$column])) { $columns[] = $column; $values[] = '`'.$column.'`'; }
        }
        if (isset($available['created_at'])) { $columns[] = 'created_at'; $values[] = 'NOW()'; }
        $statement = $pdo->prepare('INSERT INTO offer_contact_assignments (`'.implode('`,`', $columns).'`) '
            .'SELECT '.implode(',', $values)." FROM offer_contact_assignments WHERE offer_id=:source_offer_id AND assignment_role IN ('dispatcher','warehouse')");
        $statement->execute([':target_offer_id'=>$targetId, ':source_offer_id'=>$sourceId]);
    }
}
