<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\LeadCatalogService;
use DomainException;
use PDO;

/** Existing note/comment display contract; no lead access, schema maintenance or write permission. */
final class TenantOfferShowComments
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $id): array
    {
        if (!OfferReadMode::enabled()) { throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.'); }
        if (!$this->pdo->inTransaction()) { throw new \LogicException('Offer comments require a snapshot transaction.'); }
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        // User decision 12.10.2026: notes and comments share the existing comments.view right.
        $canViewOfferComments = (new OfferObjectPermission($this->pdo))->permits($actor, $tenant, $id, 'action.offers.comments.view');
        $offerNotes = $offerCommentLeads = $commentErrors = [];
        if ($canViewOfferComments) {
            try {
                if (DatabaseSchema::cachedTableExists($this->pdo, 'offer_notes')) {
                    $query = $this->pdo->prepare('SELECT n.*, u.name AS user_name FROM offer_notes n LEFT JOIN users u ON u.id=n.user_id WHERE n.offer_id=? ORDER BY n.created_at DESC,n.id DESC LIMIT 12');
                    $query->execute([$id]);
                    $offerNotes = $query->fetchAll(PDO::FETCH_ASSOC);
                }
            } catch (\Throwable) { $commentErrors[] = 'Angebotsnotizen konnten nicht geladen werden.'; }
            try {
                if (DatabaseSchema::cachedTableExists($this->pdo, 'leads')) {
                    // Unassigned historical comments inherit their explicit, validated offer/customer
                    // relation. A conflicting explicit tenant is never inherited or disclosed.
                    // Required tenant/deletion columns fail closed; a metadata error must not remove filters.
                    $where = ['l.offer_id=?', 'l.customer_id=?', 'l.source="offer_comment"', '(l.tenant_id=? OR l.tenant_id IS NULL)', 'l.deleted_at IS NULL'];
                    $params = [$id, (int)$offer['customer_id'], $tenant];
                    $query = $this->pdo->prepare('SELECT l.*,u.name AS user_name FROM leads l LEFT JOIN users u ON u.id=l.created_by WHERE '.implode(' AND ', $where).' ORDER BY l.created_at DESC,l.id DESC LIMIT 12');
                    $query->execute($params);
                    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
                    $statuses = LeadCatalogService::statuses($this->pdo, false);
                    foreach ($rows as &$row) { $row['status_label'] = LeadCatalogService::label($statuses, (string)($row['status_code'] ?? 'open')); }
                    unset($row);
                    $offerCommentLeads = $rows;
                }
            } catch (\Throwable) { $commentErrors[] = 'Angebotskommentare konnten nicht geladen werden.'; }
        }
        $offerCommentCount = count($offerNotes) + count($offerCommentLeads);
        return compact('canViewOfferComments', 'offerNotes', 'offerCommentLeads', 'offerCommentCount', 'commentErrors');
    }
}
