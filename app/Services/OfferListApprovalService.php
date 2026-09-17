<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

final class OfferListApprovalService
{
    /** Load decisions for the displayed page in one query, preserving list scope. */
    public function enrich(PDO $pdo, array $offers): array
    {
        $ids = [];
        foreach ($offers as $offer) {
            if (OfferStatusService::key((string)($offer['status'] ?? '')) === 'approval_pending' && (int)($offer['id'] ?? 0) > 0) {
                $ids[(int)$offer['id']] = (int)$offer['id'];
            }
        }
        if (!$ids || !DatabaseSchema::tableExists($pdo, 'offer_approvals')) { return $offers; }
        $stmt = $pdo->prepare('SELECT oa.offer_id, oa.approver_contact_id, oa.status, wc.name AS approver_name
            FROM offer_approvals oa LEFT JOIN wenzel_contacts wc ON wc.id=oa.approver_contact_id
            WHERE oa.offer_id IN ('.implode(',', array_fill(0, count($ids), '?')).') ORDER BY wc.name, oa.id');
        $stmt->execute(array_values($ids));
        $byOffer = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) { $byOffer[(int)$row['offer_id']][] = $row; }
        foreach ($offers as &$offer) {
            if (isset($ids[(int)$offer['id']])) { $offer['approval_details'] = $byOffer[(int)$offer['id']] ?? []; }
        }
        unset($offer);
        return $offers;
    }
}
