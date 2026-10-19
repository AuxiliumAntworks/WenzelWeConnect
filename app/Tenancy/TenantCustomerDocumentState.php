<?php
declare(strict_types=1);
namespace App\Tenancy;
use DomainException;
use PDO;

/** Internal snapshot after live authorisation; caller owns the transaction. */
final class TenantCustomerDocumentState
{
    public function __construct(private readonly PDO $pdo) {}
    public function capture(int $tenant,int $offer,int $document,bool $lock): array
    {
        $query=$this->pdo->prepare('SELECT d.* FROM customer_documents d WHERE d.id=? AND d.tenant_id=? AND COALESCE(d.offer_id,0)=?
            AND d.document_type IN ("letter","upload")'.($lock?' FOR UPDATE':''));
        $query->execute([$document,$tenant,$offer]);$row=$query->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Dokument nicht verfügbar.');
        // Only tenant-owned attachment metadata is loaded. Broken links may still be revoked.
        $query=$this->pdo->prepare('SELECT a.*,d.id owned_id,d.document_type,d.title,d.original_name,d.stored_name,d.mime_type,d.file_size,d.storage_path,d.updated_at
            FROM customer_document_attachments a LEFT JOIN customer_documents d ON d.id=a.attachment_document_id AND d.tenant_id=?
            WHERE a.document_id=? ORDER BY a.sort_order,a.attachment_document_id');
        $query->execute([$tenant,$document]);$attachments=$query->fetchAll(PDO::FETCH_ASSOC);
        $query=$this->pdo->prepare('SELECT * FROM customer_document_approvals WHERE document_id=? ORDER BY id');
        $query->execute([$document]);$approvals=$query->fetchAll(PDO::FETCH_ASSOC);
        $query=$this->pdo->prepare('SELECT COALESCE(MAX(id),0) FROM customer_document_events WHERE document_id=?');
        $query->execute([$document]);$lastEvent=(int)$query->fetchColumn();
        return ['document'=>$row,'attachments'=>$attachments,'approvals'=>$approvals,'last_event'=>$lastEvent];
    }

    public static function version(array $captured): string { return hash('sha256',json_encode($captured,JSON_THROW_ON_ERROR)); }
}
