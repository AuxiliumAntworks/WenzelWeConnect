<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\CustomerDocumentService;
use DomainException;
use LogicException;
use PDO;
use Throwable;

/** Historical document details only; recipient choices and write actions are separate. */
final class TenantOfferCustomerDocumentDetail
{
    public function __construct(private readonly PDO $pdo) {}

    public function data(int $actor, int $tenant, int $offerId, int $documentId): array
    {
        if (!TenantCustomerDocumentMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($actor < 1 || $tenant < 1 || $offerId < 0 || $documentId < 1) {
            throw new DomainException('Dokument nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentdetails benötigen eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $data=$this->inSnapshot($actor,$tenant,$offerId,$documentId);
            $this->pdo->commit();
            return $data;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    /** Caller owns a repeatable-read snapshot; this method never commits or rolls it back. */
    public function inSnapshot(int $actor,int $tenant,int $offerId,int $documentId): array
    {
        if (!TenantCustomerDocumentMode::enabled() || (min($actor,$tenant,$documentId)<1 || $offerId<0)) throw new DomainException('Dokument nicht verfügbar.');
        if (!$this->pdo->inTransaction()) throw new LogicException('Dokumentdaten benötigen eine bestehende Lesemomentaufnahme.');
        $captured=(new TenantCustomerDocumentAccess($this->pdo))->document($actor,$tenant,$documentId);
        if ((int)($captured['offer_id']??0)!==$offerId) throw new DomainException('Falscher Angebotsbezug.');

        // Reuse the exact existing detail projection only inside this authorised snapshot.
        // requireReady() does no company backfill/schema maintenance in the tenant read transaction.
        $document = CustomerDocumentService::document($this->pdo, $documentId);
        foreach ($captured as $field => $value) {
            if (!array_key_exists($field, $document) || $document[$field] !== $value) {
                throw new LogicException('Dokumentprojektion stimmt nicht mit der Lesemomentaufnahme überein.');
            }
        }
        $statement = $this->pdo->prepare('SELECT d.* FROM customer_document_attachments a
            LEFT JOIN customer_documents d ON d.id=a.attachment_document_id
            WHERE a.document_id=? ORDER BY a.sort_order,a.attachment_document_id');
        $statement->execute([$documentId]);
        $attachments = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($attachments as $attachment) {
            if ((int)($attachment['id'] ?? 0) < 1
                || (int)($attachment['tenant_id'] ?? 0) !== $tenant
                || ($attachment['document_type'] ?? '') !== 'upload') {
                throw new DomainException('Dokumentanlage überschreitet die Mandantengrenze.');
            }
        }
        // Historical actors and customer references are retained, even after reassignment.
        $approvals = CustomerDocumentService::approvalRows($this->pdo, $documentId);
        $events = CustomerDocumentService::eventRows($this->pdo, $documentId);
        $statement = $this->pdo->prepare('SELECT * FROM customer_document_access_log WHERE document_id=:id ORDER BY created_at DESC,id DESC LIMIT 100');
        $statement->execute([':id'=>$documentId]);
        $downloads = $statement->fetchAll(PDO::FETCH_ASSOC);
        $documentFeatureWarnings = [];
        if (!DatabaseSchema::cachedHasColumn($this->pdo, 'customer_documents', 'approval_mode')) {
            $documentFeatureWarnings[] = 'Migration 245 für die wählbare Freigaberegel fehlt.';
        }
        if (!DatabaseSchema::cachedTableExists($this->pdo, 'customer_document_versions')) {
            $documentFeatureWarnings[] = 'Migration 246 für Dokumentversionen und Undo fehlt.';
        }
        if (!DatabaseSchema::cachedTableExists($this->pdo, 'customer_document_pdf_password_history')) {
            $documentFeatureWarnings[] = 'Migration 247 für PDF-Schutzkennwort und Passworthistorie fehlt.';
        }
        return compact('document', 'approvals', 'attachments', 'events', 'downloads', 'documentFeatureWarnings')
            + ['tenantId'=>$tenant, 'offerId'=>$offerId];
    }
}
