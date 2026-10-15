<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;

/** Open a stored customer upload only through its tenant-owned offer. */
final class TenantOfferCustomerDocument
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** @return array{stream:resource,filename:string,mime:string,size:int} */
    public function open(int $actor, int $tenant, int $offerId, int $documentId): array
    {
        if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($actor < 1 || $tenant < 1 || $offerId < 1 || $documentId < 1) {
            throw new DomainException('Dokument nicht verfügbar.');
        }
        if ($this->pdo->inTransaction()) throw new LogicException('Dokumentabruf benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        $stream = null;
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'documents.download');
            $query = $this->pdo->prepare('SELECT d.* FROM customer_documents d
                INNER JOIN offers o ON o.id=d.offer_id AND o.tenant_id=?
                WHERE d.id=? AND d.offer_id=? AND d.tenant_id=? AND d.document_type="upload" LIMIT 1');
            $query->execute([$tenant, $documentId, $offerId, $tenant]);
            $document = $query->fetch(PDO::FETCH_ASSOC);
            if (!$document) throw new DomainException('Dokument nicht verfügbar.');
            $customerId = (int)$document['customer_id'];
            $stored = (string)($document['stored_name'] ?? '');
            $relative = (string)($document['storage_path'] ?? '');
            if ($customerId < 1 || $stored === '' || $stored === '.' || $stored === '..'
                || str_contains($stored, '/') || str_contains($stored, '\\')
                || $relative !== $customerId.'/'.$stored) {
                throw new DomainException('Dokumentpfad ist ungültig.');
            }
            $project = realpath($this->projectRoot);
            $root = $project === false ? false : realpath($project.'/storage/customer_documents');
            if ($project === false || $root !== $project.'/storage/customer_documents'
                || is_link($project.'/storage') || is_link($project.'/storage/customer_documents')) {
                throw new RuntimeException('Datei nicht gefunden.', 404);
            }
            $directory = $root.'/'.$customerId;
            $path = $directory.'/'.$stored;
            if (is_link($directory) || is_link($path) || !is_file($path) || !is_readable($path)
                || realpath($path) !== $path) {
                throw new RuntimeException('Datei nicht gefunden.', 404);
            }
            $stream = fopen($path, 'rb');
            if ($stream === false) throw new RuntimeException('Datei konnte nicht geöffnet werden.', 404);
            $size = fstat($stream)['size'] ?? false;
            $expectedSize = $document['file_size'] ?? null;
            if (!is_int($size) || $size < 0 || $expectedSize === null || $size !== (int)$expectedSize) {
                throw new DomainException('Dateigröße stimmt nicht.');
            }
            $originalName = (string)($document['original_name'] ?? '');
            $filename = basename(str_replace('\\', '/', $originalName !== '' ? $originalName : (string)($document['title'] ?? '')));
            $filename = preg_replace('/[\x00-\x1f\x7f"\\\\]+/u', '', $filename) ?? '';
            if ($filename === '') $filename = 'dokument';
            $mime = (string)($document['mime_type'] ?? '');
            if (!preg_match('~\A[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+\z~D', $mime)) {
                $mime = 'application/octet-stream';
            }
            $this->pdo->commit();
            return compact('stream', 'filename', 'mime', 'size');
        } catch (Throwable $error) {
            if (is_resource($stream)) fclose($stream);
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
