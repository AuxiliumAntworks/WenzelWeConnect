<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Capture the linked letter and every attachment in one tenant-bound read snapshot. */
final class TenantOfferCustomerLetterCapture
{
    public function __construct(private readonly PDO $pdo) {}

    /** Run a read-only consumer while the verified document and attachments share the same snapshot. */
    public function withSnapshot(int $actor, int $tenant, int $offerId, int $documentId, callable $consume): mixed
    {
        if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($actor < 1 || $tenant < 1 || $offerId < 1 || $documentId < 1) {
            throw new DomainException('Brief nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Briefabruf benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'documents.download');
            $statement = $this->pdo->prepare('SELECT d.* FROM customer_documents d
                INNER JOIN offers o ON o.id=d.offer_id AND o.tenant_id=?
                WHERE d.id=? AND d.offer_id=? AND d.tenant_id=? AND d.document_type="letter" LIMIT 1');
            $statement->execute([$tenant, $documentId, $offerId, $tenant]);
            $document = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$document) throw new DomainException('Brief nicht verfügbar.');
            $statement = $this->pdo->prepare('SELECT d.* FROM customer_document_attachments a
                LEFT JOIN customer_documents d ON d.id=a.attachment_document_id
                WHERE a.document_id=? ORDER BY a.sort_order,a.attachment_document_id');
            $statement->execute([$documentId]);
            $attachments = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($attachments as $attachment) {
                if ((int)($attachment['id'] ?? 0) < 1
                    || (int)($attachment['tenant_id'] ?? 0) !== $tenant
                    || (string)($attachment['document_type'] ?? '') !== 'upload') {
                    throw new DomainException('Briefanlage überschreitet die Mandantengrenze.');
                }
            }
            $result = $consume($document, $attachments);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
