<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Original offer files and linked lead metadata; customer documents use their own shared boundary. */
final class TenantOfferDocumentSources
{
    public function __construct(private readonly PDO $pdo) {}

    /** Preserve the existing document view's row fields/order without reading files or maintaining data. */
    public function data(int $actor, int $tenant, int $offerId): array
    {
        if (!OfferReadMode::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if (min($actor, $tenant, $offerId) < 1) {
            throw new DomainException('Angebot nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Angebotsdokumente benötigen eine eigene Lesemomentaufnahme.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $data = $this->inSnapshot($actor, $tenant, $offerId);
            $this->pdo->commit();
            return $data;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Compose the document overview inside its caller's single read snapshot. */
    public function inSnapshot(int $actor, int $tenant, int $offerId): array
    {
        if (!OfferReadMode::enabled() || min($actor, $tenant, $offerId) < 1) {
            throw new DomainException('Angebot nicht verfügbar.');
        }
        if (!$this->pdo->inTransaction()) throw new LogicException('Eine Lesemomentaufnahme ist erforderlich.');
        $access = new TenantOfferAccess($this->pdo);
        $access->offer($actor, $tenant, $offerId, 'view');
        $access->offer($actor, $tenant, $offerId, 'documents.view');
        $query = $this->pdo->prepare('SELECT o.id,o.customer_id,o.offer_number,o.title,c.name customer_name
            FROM offers o JOIN customers c ON c.id=o.customer_id
            WHERE o.id=? AND o.tenant_id=? LIMIT 1');
        $query->execute([$offerId, $tenant]);
        $documentOffer = $query->fetch(PDO::FETCH_ASSOC);
        if (!$documentOffer) throw new DomainException('Angebot nicht verfügbar.');

        // offer_documents is owned through offer_id, including immutable historical archives.
        $query = $this->pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=? ORDER BY created_at DESC,id DESC');
        $query->execute([$offerId]);
        $offerDocuments = $query->fetchAll(PDO::FETCH_ASSOC);
        $leadColumns = DatabaseSchema::cachedTableExists($this->pdo, 'leads')
            ? DatabaseSchema::cachedColumns($this->pdo, 'leads') : [];
        $relatedLeadDocumentsReady = isset($leadColumns['offer_id'])
            && DatabaseSchema::cachedTableExists($this->pdo, 'lead_documents');
        $relatedLeadDocuments = [];
        if ($relatedLeadDocumentsReady) {
            $deleted = isset($leadColumns['deleted_at'])
                ? ',l.deleted_at lead_deleted_at' : ',NULL lead_deleted_at';
            // Keep historic deleted/cross-customer links, as in the existing download boundary.
            // A missing or conflicting lead tenant never inherits ownership from its offer link.
            $query = $this->pdo->prepare('SELECT d.*,l.id lead_id,l.subject lead_subject,l.status_code lead_status_code,
                u.name uploaded_by_name'.$deleted.'
                FROM lead_documents d INNER JOIN leads l ON l.id=d.lead_id
                LEFT JOIN users u ON u.id=d.uploaded_by
                WHERE l.offer_id=? AND l.tenant_id=? ORDER BY d.created_at DESC,d.id DESC');
            $query->execute([$offerId, $tenant]);
            $relatedLeadDocuments = $query->fetchAll(PDO::FETCH_ASSOC);
        }
        return ['offerId'=>$offerId, 'tenantId'=>$tenant, 'documentOffer'=>$documentOffer,
            'offerDocuments'=>$offerDocuments, 'relatedLeadDocumentsReady'=>$relatedLeadDocumentsReady,
            'relatedLeadDocuments'=>$relatedLeadDocuments];
    }
}
