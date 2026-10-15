<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Resolve a linked lead document only through the current offer and its tenant. */
final class TenantOfferLeadDocument
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** @return array{stream:resource,filename:string,mime:string,size:int} */
    public function open(int $actor, int $tenant, int $offerId, int $documentId): array
    {
        if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($offerId < 1 || $documentId < 1) throw new DomainException('Dokument nicht verfügbar.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Dokumentabruf benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        $stream = null;
        try {
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'documents.download');
            $query = $this->pdo->prepare('SELECT d.*,l.id AS linked_lead_id FROM lead_documents d INNER JOIN leads l ON l.id=d.lead_id AND l.offer_id=? AND l.tenant_id=? WHERE d.id=? LIMIT 1');
            $query->execute([$offerId, $tenant, $documentId]);
            $document = $query->fetch(PDO::FETCH_ASSOC);
            if (!$document) throw new DomainException('Dokument nicht verfügbar.');
            $leadId = (int)$document['linked_lead_id'];
            $stored = (string)($document['stored_name'] ?? '');
            $relative = (string)($document['storage_path'] ?? '');
            if ($stored === '' || $stored === '.' || $stored === '..' || str_contains($stored, '/') || str_contains($stored, '\\')
                || $relative !== $leadId.'/'.$stored) throw new DomainException('Dokumentpfad ist ungültig.');
            $project = realpath($this->projectRoot);
            $root = realpath($this->projectRoot.'/storage/lead_documents');
            if ($project === false || $root !== $project.'/storage/lead_documents'
                || is_link($project.'/storage') || is_link($project.'/storage/lead_documents')) {
                throw new RuntimeException('Datei nicht gefunden.', 404);
            }
            $directory = $root.'/'.$leadId;
            $path = $directory.'/'.$stored;
            if (is_link($directory) || is_link($path) || !is_file($path) || !is_readable($path) || realpath($path) !== $path) {
                throw new RuntimeException('Datei nicht gefunden.', 404);
            }
            $stream = fopen($path, 'rb');
            if ($stream === false) throw new RuntimeException('Datei konnte nicht geöffnet werden.', 404);
            $size = fstat($stream)['size'] ?? false;
            if (!is_int($size) || $size < 0 || $size !== (int)$document['file_size']) {
                throw new DomainException('Dateigröße stimmt nicht.');
            }
            $filename = basename(str_replace('\\', '/', (string)$document['original_name']));
            $filename = preg_replace('/[\x00-\x1f\x7f"\\\\]+/u', '', $filename) ?? '';
            if ($filename === '') $filename = 'dokument';
            $mime = (string)($document['mime_type'] ?? '');
            if (!preg_match('~\A[a-zA-Z0-9!#$&^_.+-]+/[a-zA-Z0-9!#$&^_.+-]+\z~D', $mime)) $mime = 'application/octet-stream';
            $this->pdo->commit();
            return compact('stream', 'filename', 'mime', 'size');
        } catch (Throwable $error) {
            if (is_resource($stream)) fclose($stream);
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
