<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Only committed, tenant-owned immutable artifacts; never a recursive registration of arbitrary server files. */
final class AuthenticityFileIndexer
{
    public const SOURCES = ['offer_pdf','tender_package','tender_archive'];
    public function __construct(private readonly PDO $pdo, private readonly string $root, private readonly AuthenticityService $service) {}

    /** @return array{checked:int,registered:int,existing:int,invalid:int,after:int,more:bool,available:bool} */
    public function batch(string $source, int $after = 0, int $limit = 250, ?string $from = null, bool $apply = false, bool $onlyNew = false): array
    {
        if ($this->pdo->inTransaction()) { throw new RuntimeException('Dateiregister liest ausschließlich bestätigte Daten außerhalb einer Fachtransaktion.'); }
        if (!in_array($source, self::SOURCES, true) || $after < 0 || $limit < 1 || $limit > 1000) { throw new \InvalidArgumentException('Ungültiger Indexlauf.'); }
        if ($from !== null && !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $from)) { throw new \InvalidArgumentException('Startzeit im Format YYYY-MM-DD HH:MM:SS erforderlich.'); }
        [$table, $sql, $base, $pattern] = match ($source) {
            'offer_pdf' => ['offer_documents', "SELECT d.id,o.tenant_id,d.offer_id owner_id,d.file_path path,d.sha256,d.file_size size_bytes FROM offer_documents d JOIN offers o ON o.id=d.offer_id JOIN app_tenants t ON t.id=o.tenant_id AND t.access_enabled=1 WHERE d.document_type='pdf' AND d.is_immutable=1 AND d.archive_event IS NOT NULL", '', '~^storage/offer_pdf_archive/\d{4}/\d{2}/%d/[A-Za-z0-9_-]+\.pdf$~D'],
            'tender_package' => ['tenant_tender_public_links', 'SELECT d.id,d.tenant_id,d.tender_id owner_id,d.storage_path path,d.package_sha256 sha256,d.size_bytes FROM tenant_tender_public_links d JOIN tenders parent ON parent.id=d.tender_id AND parent.tenant_id=d.tenant_id JOIN app_tenants t ON t.id=d.tenant_id AND t.access_enabled=1 WHERE 1=1', 'storage/tender_public_packages/', '~^\d{4}/\d{2}/%d/[a-f0-9]{48}\.zip$~D'],
            'tender_archive' => ['tenant_tender_archives', 'SELECT d.id,d.tenant_id,d.tender_id owner_id,d.storage_path path,d.sha256,d.size_bytes FROM tenant_tender_archives d JOIN tenders parent ON parent.id=d.tender_id AND parent.tenant_id=d.tenant_id JOIN app_tenants t ON t.id=d.tenant_id AND t.access_enabled=1 WHERE 1=1', 'storage/tender_archives/', '~^\d{4}/\d{2}/%d/[a-f0-9]{48}\.zip$~D'],
        };
        $result = ['checked'=>0, 'registered'=>0, 'existing'=>0, 'invalid'=>0, 'after'=>$after, 'more'=>false, 'available'=>DatabaseSchema::tableExists($this->pdo, $table)];
        if (!$result['available']) { return $result; }
        $parameters = [$after];
        $sql .= ' AND d.id>?';
        if ($from !== null) { $sql .= ' AND d.created_at>=?'; $parameters[] = $from; }
        $s = $this->pdo->prepare($sql.' ORDER BY d.id LIMIT '.($limit + 1)); $s->execute($parameters);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC); $result['more'] = count($rows) > $limit;
        foreach (array_slice($rows, 0, $limit) as $row) {
            $result['after'] = (int)$row['id']; $result['checked']++;
            try {
                if ((int)$row['tenant_id'] < 1 || !preg_match(sprintf($pattern, (int)$row['owner_id']), (string)$row['path'])
                    || !preg_match('/^[a-f0-9]{64}$/D', (string)$row['sha256'])) { throw new RuntimeException('Ungültige Zuordnung.'); }
                if ($onlyNew && $this->service->hasRegisteredFile((int)$row['tenant_id'], $row['sha256'])) { $result['existing']++; continue; }
                $path = realpath($this->root);
                if ($path === false) { throw new RuntimeException('Projektverzeichnis fehlt.'); }
                foreach (explode('/', $base.$row['path']) as $part) {
                    $path .= '/'.$part;
                    if (is_link($path)) { throw new RuntimeException('Dateiverknüpfung nicht zulässig.'); }
                }
                if (!is_file($path) || filesize($path) !== (int)$row['size_bytes']) { throw new RuntimeException('Datei fehlt oder Größe abweichend.'); }
                $actual = hash_file('sha256', $path);
                if ($actual === false || !hash_equals($row['sha256'], $actual)) { throw new RuntimeException('Dateiinhalt abweichend.'); }
                if ($apply) { $this->service->registerFile((int)$row['tenant_id'], $actual, (int)$row['size_bytes'], $source, (string)$row['id']); $result['registered']++; }
            } catch (\Throwable) { $result['invalid']++; }
        }
        return $result;
    }
}
