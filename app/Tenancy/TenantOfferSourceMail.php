<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Read an original offer mail only through its currently authorized tenant offer. */
final class TenantOfferSourceMail
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    /** @return array{filename:string,binary:string} */
    public function download(int $actor, int $tenant, int $documentId): array
    {
        if (!OfferReadMode::enabled()) throw new DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if ($documentId < 1) throw new DomainException('Originalmail nicht verfügbar.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Originalmail-Abruf benötigt eine eigene Lesemomentaufnahme.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $query = $this->pdo->prepare('SELECT d.* FROM offer_documents d INNER JOIN offers o ON o.id=d.offer_id AND o.tenant_id=? WHERE d.id=? AND d.document_type="attachment" AND d.mime_type="message/rfc822" LIMIT 1');
            $query->execute([$tenant, $documentId]);
            $document = $query->fetch(PDO::FETCH_ASSOC);
            if (!$document) throw new DomainException('Originalmail nicht verfügbar.');
            $offerId = (int)$document['offer_id'];
            $access = new TenantOfferAccess($this->pdo);
            $access->offer($actor, $tenant, $offerId, 'view');
            $access->offer($actor, $tenant, $offerId, 'documents.download');
            $binary = $this->readFile($offerId, $document);
            $filename = $this->safeFilename($document);
            $this->pdo->commit();
            return compact('filename', 'binary');
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function readFile(int $offerId, array $document): string
    {
        $relative = (string)($document['file_path'] ?? '');
        if (!preg_match('~\Astorage/offer_mail_originals/[0-9]{4}/(?:0[1-9]|1[0-2])/'.$offerId.'/[\p{L}\p{N}_.-]+\.eml\z~uD', $relative)
            || str_contains($relative, '/../') || str_contains($relative, '/./')) {
            throw new DomainException('Originalmail-Zuordnung ist ungültig.');
        }
        $root = realpath($this->projectRoot);
        if ($root === false) throw new RuntimeException('Originalmail-Datei nicht gefunden.', 404);
        $path = $root;
        foreach (explode('/', $relative) as $part) {
            $path .= DIRECTORY_SEPARATOR.$part;
            if (is_link($path)) throw new DomainException('Originalmail-Verknüpfungen sind nicht zulässig.');
        }
        if (!is_file($path) || realpath($path) !== $path || !is_readable($path)) {
            throw new RuntimeException('Originalmail-Datei nicht gefunden.', 404);
        }
        $binary = file_get_contents($path);
        if (!is_string($binary)) throw new RuntimeException('Originalmail-Datei nicht lesbar.', 404);
        $size = (int)($document['file_size'] ?? 0);
        if ($size > 0 && strlen($binary) !== $size) throw new DomainException('Originalmail-Größe stimmt nicht.');
        $expected = (string)($document['sha256'] ?? '');
        if ($expected !== '' && (!preg_match('/\A[a-f0-9]{64}\z/D', $expected) || !hash_equals($expected, hash('sha256', $binary)))) {
            throw new DomainException('Prüfsumme der Originalmail ist ungültig.');
        }
        return $binary;
    }

    private function safeFilename(array $document): string
    {
        $name = basename(str_replace('\\', '/', (string)($document['file_name'] ?? '')));
        $name = preg_replace('/[\x00-\x1f\x7f"\\\\]+/u', '', $name) ?? '';
        return $name !== '' ? $name : 'Originalmail.eml';
    }
}
