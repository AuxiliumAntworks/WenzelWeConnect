<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Reads immutable legacy archives through their verified tenant-owned offer. Never generates PDFs. */
final class TenantOfferArchive
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    public function listing(int $actor, int $tenant, int $offerId): array
    {
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, 'archives.view');
        $query = $this->pdo->prepare("SELECT id,file_name,file_size,archive_event,offer_status_snapshot,archived_at FROM offer_documents WHERE offer_id=? AND document_type='pdf' AND archive_event IS NOT NULL AND is_immutable=1 ORDER BY archived_at DESC,id DESC");
        $query->execute([$offerId]);
        return ['offer'=>$offer, 'archives'=>$query->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function download(int $actor, int $tenant, int $offerId, int $documentId): array
    {
        if ($this->pdo->inTransaction()) { throw new \LogicException('Archive download owns transaction'); }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, 'archives.download', true);
            $query = $this->pdo->prepare("SELECT * FROM offer_documents WHERE id=? AND offer_id=? AND document_type='pdf' AND archive_event IS NOT NULL AND is_immutable=1 FOR UPDATE");
            $query->execute([$documentId, $offerId]);
            $document = $query->fetch(PDO::FETCH_ASSOC);
            if (!$document) { throw new DomainException('Archivstand für dieses Angebot nicht verfügbar.'); }
            $binary = $this->readFile($offerId, $document);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                ->execute([$tenant,$offerId,$actor,'archives.download',bin2hex(random_bytes(16)),json_encode(['document_id'=>$documentId,'sha256'=>$document['sha256'],'size'=>strlen($binary)],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            // Do not expose stored paths or trust a database filename in response headers.
            return ['filename'=>'angebot-'.$offerId.'-archiv-'.$documentId.'.pdf','binary'=>$binary];
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $error;
        }
    }

    /** Internal workflow read under caller transaction and its specific action authority. */
    public function forWorkflow(int $actor,int $tenant,int $offer,int $document,string $action): string
    {
        if(!$this->pdo->inTransaction()||!in_array($action,['approval.approve','approval.reject','pdf.send','pdf.open','pdf.download','link.send'],true))throw new \LogicException('Invalid archive workflow context.');
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,$action,true);
        $s=$this->pdo->prepare("SELECT * FROM offer_documents WHERE id=? AND offer_id=? AND is_immutable=1 AND document_type='pdf' AND archive_event IS NOT NULL FOR UPDATE");
        $s->execute([$document,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Freigabedokument nicht verfügbar.');
        return $this->readFile($offer,$row);
    }

    private function readFile(int $offerId, array $document): string
    {
        $relative = (string)$document['file_path'];
        // Existing archives use YYYY/MM/offerId/file. A path belonging to another offer is never accepted.
        if (!preg_match('~\Astorage/offer_pdf_archive/[0-9]{4}/(?:0[1-9]|1[0-2])/'.$offerId.'/[A-Za-z0-9_-]+\.pdf\z~D', $relative)
            || !preg_match('/\A[a-f0-9]{64}\z/D', (string)$document['sha256'])) {
            throw new DomainException('Archivzuordnung oder Prüfsumme ist ungültig.');
        }
        $root = realpath($this->projectRoot);
        if ($root === false) { throw new DomainException('Archivdatei ist nicht verfügbar.'); }
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            $path .= DIRECTORY_SEPARATOR.$part;
            if (is_link($path)) { throw new DomainException('Archivverknüpfungen sind nicht zulässig.'); }
        }
        if (!is_file($path) || realpath($path) !== $path) { throw new DomainException('Archivdatei ist nicht verfügbar.'); }
        $size = (int)$document['file_size'];
        if ($size < 5 || $size > 64 * 1024 * 1024 || filesize($path) !== $size) { throw new DomainException('Archivgröße stimmt nicht.'); }
        $handle = @fopen($path, 'rb');
        if (!$handle) { throw new DomainException('Archivdatei ist nicht lesbar.'); }
        try { $binary = stream_get_contents($handle, $size + 1); } finally { fclose($handle); }
        if (!is_string($binary) || strlen($binary) !== $size || !str_starts_with($binary, '%PDF-')
            || !hash_equals((string)$document['sha256'], hash('sha256', $binary))) {
            throw new DomainException('Archivdatei ist beschädigt oder wurde verändert.');
        }
        return $binary;
    }
}
