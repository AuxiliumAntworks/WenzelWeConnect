<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Delete a document linked to exactly one offer in the selected tenant. */
final class TenantOfferRelatedDocumentDelete
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** @return array{lead_id:int,document_name:string,file_deleted:bool} */
    public function delete(int $actor, int $tenant, int $offerId, int $documentId, string $source,
        ?string $ip = null, ?string $userAgent = null): array
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        }
        if ($actor < 1 || $tenant < 1 || $offerId < 1 || $documentId < 1
            || !in_array($source, ['customer_document', 'lead_document'], true)) {
            throw new InvalidArgumentException('Ungültige Dokumentauswahl.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentlöschung benötigt eine eigene Schreibtransaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'documents.remove', true);
            if ($source === 'lead_document') {
                $select = $this->pdo->prepare('SELECT d.*,l.id AS linked_lead_id FROM lead_documents d
                    INNER JOIN leads l ON l.id=d.lead_id AND l.tenant_id=? AND l.offer_id=?
                    WHERE d.id=? LIMIT 1 FOR UPDATE');
                $select->execute([$tenant, $offerId, $documentId]);
            } else {
                $select = $this->pdo->prepare('SELECT d.* FROM customer_documents d
                    WHERE d.id=? AND d.offer_id=? AND d.tenant_id=? LIMIT 1 FOR UPDATE');
                $select->execute([$documentId, $offerId, $tenant]);
            }
            $document = $select->fetch(PDO::FETCH_ASSOC);
            if (!$document) throw new DomainException('Das Dokument gehört nicht zu diesem Angebot.');
            $leadId = $source === 'lead_document' ? (int)$document['linked_lead_id'] : 0;
            $owner = $source === 'lead_document' ? $leadId : (int)$document['customer_id'];
            $file = $this->filePath($source, $owner, $document);
            $fileStat = $file === null ? null : @lstat($file);
            if ($file !== null && $fileStat === false) throw new RuntimeException('Dokumentdatei konnte nicht geprüft werden.');
            $delete = $this->pdo->prepare($source === 'lead_document'
                ? 'DELETE FROM lead_documents WHERE id=? AND lead_id=?'
                : 'DELETE FROM customer_documents WHERE id=? AND offer_id=? AND tenant_id=?');
            $delete->execute($source === 'lead_document'
                ? [$documentId, $leadId] : [$documentId, $offerId, $tenant]);
            if ($delete->rowCount() !== 1) throw new RuntimeException('Dokument konnte nicht eindeutig gelöscht werden.');
            $name = (string)($document['original_name'] ?? $document['document_number'] ?? $document['title'] ?? ('Dokument #'.$documentId));
            $auditData = ['document_id'=>$documentId, 'document_source'=>$source,
                'document_name'=>$name, 'lead_id'=>$leadId ?: null, 'tenant_id'=>$tenant,
                'file_deleted'=>$file === null];
            $audit = $this->pdo->prepare('INSERT INTO audit_logs
                (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at)
                VALUES (?,"offer.related_document.deleted","offer",?,?,?,?,?,NOW())');
            $audit->execute([$actor, (string)$offerId, $ip, $userAgent, null,
                json_encode($auditData, JSON_THROW_ON_ERROR)]);
            $auditId = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }

        // The filesystem is outside the DB transaction. Preserve the legacy result when cleanup fails.
        $fileDeleted = $file === null;
        if ($file !== null) {
            $current = @lstat($file);
            if ($current !== false && !is_link($file) && $fileStat !== false
                && $current['dev'] === $fileStat['dev'] && $current['ino'] === $fileStat['ino']) {
                $fileDeleted = @unlink($file);
            }
            if (!$fileDeleted) error_log('Offer related document file cleanup incomplete: audit '.$auditId);
            $auditData['file_deleted'] = $fileDeleted;
            try {
                $update = $this->pdo->prepare('UPDATE audit_logs SET new_data=? WHERE id=? AND event_type="offer.related_document.deleted"');
                $update->execute([json_encode($auditData, JSON_THROW_ON_ERROR), $auditId]);
            } catch (Throwable $error) {
                error_log('Offer related document file cleanup audit update failed: '.get_class($error));
            }
        }
        return ['lead_id'=>$leadId, 'document_name'=>$name, 'file_deleted'=>$fileDeleted];
    }

    private function filePath(string $source, int $owner, array $document): ?string
    {
        $stored = (string)($document['stored_name'] ?? '');
        $relative = (string)($document['storage_path'] ?? '');
        if ($stored === '' && $relative === '') return null;
        if ($owner < 1 || $stored === '' || $stored === '.' || $stored === '..'
            || str_contains($stored, '/') || str_contains($stored, '\\')
            || $relative !== $owner.'/'.$stored) {
            throw new DomainException('Dokumentpfad ist ungültig.');
        }
        $project = realpath($this->projectRoot);
        if ($project === false) throw new RuntimeException('Dokumentverzeichnis nicht verfügbar.');
        $base = $project.'/storage';
        $root = $base.'/'.($source === 'lead_document' ? 'lead_documents' : 'customer_documents');
        $dir = $root.'/'.$owner;
        $path = $dir.'/'.$stored;
        foreach ([$base, $root, $dir, $path] as $part) {
            if (is_link($part)) throw new DomainException('Dokumentpfad ist ungültig.');
        }
        if (!file_exists($path)) return null;
        if (!is_file($path) || realpath($path) !== $path) {
            throw new DomainException('Dokumentpfad ist ungültig.');
        }
        return $path;
    }
}
