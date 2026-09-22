<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTimeImmutable;
use DateTimeZone;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferPdfArchiveService
{
    public static function eventLabel(string $event): string {
        return match ($event) {
            'approved' => 'Freigabe',
            'sent' => 'Versand',
            'accepted' => 'Annahme durch Kunden',
            default => ucfirst($event),
        };
    }

    public static function root(?string $projectRoot = null): string {
        return ($projectRoot ?? dirname(__DIR__, 2)).'/storage/offer_pdf_archive';
    }

    public static function snapshot(PDO $pdo, int $offerId, string $event, ?int $actorId, ?string $pdfBinary = null, ?string $sourceFilename = null, ?string $projectRoot = null): array {
        if (\App\Tenancy\OfferReadMode::enabled()) { throw new \DomainException('Der bisherige PDF-Archivdienst ist im Mandantenpilot gesperrt.'); }
        $event = in_array($event, ['approved','sent','accepted'], true) ? $event : 'snapshot';
        if ($offerId <= 0) { throw new RuntimeException('Angebot für PDF-Archiv fehlt.'); }
        if ($pdfBinary === null) {
            [$offer, $sourceFilenameGenerated, $pdfBinary] = \App\Services\OfferPdfAttachmentService::create($pdo, $actorId, $offerId);
            if ($sourceFilename === null || trim($sourceFilename) === '') { $sourceFilename = $sourceFilenameGenerated; }
        } else {
            $st = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
            $st->execute([':id'=>$offerId]);
            $offer = $st->fetch();
            if (!$offer) { throw new RuntimeException('Angebot für PDF-Archiv nicht gefunden.'); }
        }
        if (!is_string($pdfBinary) || !str_starts_with($pdfBinary, '%PDF')) { throw new RuntimeException('PDF-Archivstand ist ungültig.'); }
        if (!DatabaseSchema::tableExists($pdo, 'offer_documents')) { throw new RuntimeException('Tabelle offer_documents fehlt. Migrationen ausführen.'); }

        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna'));
        $offerNo = preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string)($offer['offer_number'] ?? ('offer-'.$offerId)))) ?: ('offer-'.$offerId);
        $hash = hash('sha256', $pdfBinary);
        $dir = \App\Services\OfferPdfArchiveService::root($projectRoot).'/'.$now->format('Y/m').'/'.$offerId;
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new RuntimeException('PDF-Archivverzeichnis konnte nicht angelegt werden.'); }
        // Zufälliger Suffix verhindert selbst bei identischem PDF und gleicher Sekunde ein Überschreiben.
        // Archivstände sind append-only; ein vorhandener Originalstand darf niemals ersetzt werden.
        $filename = $offerNo.'_'.$event.'_'.$now->format('Y-m-d_H-i-s').'_'.substr($hash, 0, 12).'_'.bin2hex(random_bytes(3)).'.pdf';
        $absolute = $dir.'/'.$filename;
        if (file_exists($absolute)) { throw new RuntimeException('PDF-Archivstand existiert bereits und wird nicht überschrieben.'); }
        $tmp = $absolute.'.tmp-'.bin2hex(random_bytes(5));
        if (@file_put_contents($tmp, $pdfBinary, LOCK_EX) !== strlen($pdfBinary)) { @unlink($tmp); throw new RuntimeException('PDF-Archivstand konnte nicht geschrieben werden.'); }
        @chmod($tmp, 0440);
        if (!@rename($tmp, $absolute)) { @unlink($tmp); throw new RuntimeException('PDF-Archivstand konnte nicht finalisiert werden.'); }

        $relative = 'storage/offer_pdf_archive/'.$now->format('Y/m').'/'.$offerId.'/'.$filename;
        try {
            $cols = DatabaseSchema::columns($pdo, 'offer_documents');
            foreach (['archive_event','offer_status_snapshot','sha256','archived_at','is_immutable'] as $requiredArchiveColumn) {
                if (!isset($cols[$requiredArchiveColumn])) {
                    throw new RuntimeException('Migration 174_offer_pdf_archives.sql wurde noch nicht vollständig ausgeführt.');
                }
            }
            $data = [
                'offer_id'=>$offerId,
                'document_type'=>'pdf',
                'file_name'=>$filename,
                'file_path'=>$relative,
                'mime_type'=>'application/pdf',
                'file_size'=>strlen($pdfBinary),
                'created_by'=>$actorId,
            ];
            if (isset($cols['archive_event'])) { $data['archive_event']=$event; }
            if (isset($cols['offer_status_snapshot'])) { $data['offer_status_snapshot']=(string)($offer['status'] ?? ''); }
            if (isset($cols['sha256'])) { $data['sha256']=$hash; }
            if (isset($cols['archived_at'])) { $data['archived_at']=$now->format('Y-m-d H:i:s'); }
            if (isset($cols['is_immutable'])) { $data['is_immutable']=1; }
            $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
            $sqlCols=[]; $sqlVals=[]; $params=[];
            foreach ($keys as $key) { $sqlCols[]='`'.$key.'`'; $sqlVals[]=':'.$key; $params[':'.$key]=$data[$key]; }
            if (isset($cols['created_at'])) { $sqlCols[]='`created_at`'; $sqlVals[]='NOW()'; }
            $pdo->prepare('INSERT INTO offer_documents ('.implode(',',$sqlCols).') VALUES ('.implode(',',$sqlVals).')')->execute($params);
            $documentId=(int)$pdo->lastInsertId();
        } catch (Throwable $e) {
            @unlink($absolute);
            throw $e;
        }
        Audit::log('offer.pdf.archived', $actorId, 'offer', (string)$offerId, ['event'=>$event,'file'=>$relative,'sha256'=>$hash,'size'=>strlen($pdfBinary)]);
        return ['id'=>$documentId,'file_name'=>$filename,'file_path'=>$relative,'sha256'=>$hash,'size'=>strlen($pdfBinary),'event'=>$event,'archived_at'=>$now->format('Y-m-d H:i:s')];
    }

    public static function forOffer(PDO $pdo, int $offerId): array {
        if (\App\Tenancy\OfferReadMode::enabled()) { throw new \DomainException('Der bisherige PDF-Archivzugriff ist im Mandantenpilot gesperrt.'); }
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'offer_documents')) { return []; }
        try {
            $cols = DatabaseSchema::columns($pdo, 'offer_documents');
            if (!isset($cols['archive_event'])) { return []; }
            $order = isset($cols['archived_at']) ? 'COALESCE(archived_at,created_at)' : 'created_at';
            $st=$pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=:id AND document_type="pdf" AND archive_event IS NOT NULL ORDER BY '.$order.' DESC,id DESC');
            $st->execute([':id'=>$offerId]);
            return $st->fetchAll() ?: [];
        } catch (Throwable $e) { return []; }
    }

    public static function count(PDO $pdo, int $offerId): int {
        if (\App\Tenancy\OfferReadMode::enabled()) { throw new \DomainException('Der bisherige PDF-Archivzugriff ist im Mandantenpilot gesperrt.'); }
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'offer_documents')) { return 0; }
        try {
            $cols = DatabaseSchema::columns($pdo, 'offer_documents');
            if (!isset($cols['archive_event'])) { return 0; }
            $st = $pdo->prepare('SELECT COUNT(*) FROM offer_documents WHERE offer_id=:id AND document_type="pdf" AND archive_event IS NOT NULL');
            $st->execute([':id'=>$offerId]);
            return (int)$st->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }
    public static function download(PDO $pdo, int $documentId, ?int $actorId, ?string $projectRoot = null): array
    {
        if (\App\Tenancy\OfferReadMode::enabled()) { throw new \DomainException('Der bisherige PDF-Archivdownload ist im Mandantenpilot gesperrt.'); }
        if ($documentId <= 0 || !DatabaseSchema::tableExists($pdo,'offer_documents')) { throw new RuntimeException('PDF-Archivstand nicht gefunden.'); }
        $cols=DatabaseSchema::columns($pdo,'offer_documents');
        if (!isset($cols['archive_event'])) { throw new RuntimeException('Migration 174_offer_pdf_archives.sql wurde noch nicht ausgeführt.'); }
        $st=$pdo->prepare('SELECT * FROM offer_documents WHERE id=:id AND document_type="pdf" AND archive_event IS NOT NULL LIMIT 1');
        $st->execute([':id'=>$documentId]); $doc=$st->fetch();
        if (!$doc) { throw new RuntimeException('PDF-Archivstand nicht gefunden.'); }
        $relative=ltrim(str_replace('\\','/',(string)$doc['file_path']),'/');
        $canonicalRoot=realpath(($projectRoot ?? dirname(__DIR__, 2)));
        $absolute=realpath(($projectRoot ?? dirname(__DIR__, 2)).'/'.$relative);
        $archiveRoot=realpath(self::root($projectRoot));
        if (!$canonicalRoot || !$absolute || !$archiveRoot || !str_starts_with($absolute,$archiveRoot.DIRECTORY_SEPARATOR) || !is_file($absolute)) { throw new RuntimeException('Archivdatei ist am Host nicht verfügbar.'); }
        $binary=file_get_contents($absolute);
        if (!is_string($binary) || !str_starts_with($binary,'%PDF')) { throw new RuntimeException('Archivdatei ist beschädigt.'); }
        $expected=trim((string)($doc['sha256'] ?? ''));
        if ($expected !== '' && !hash_equals($expected,hash('sha256',$binary))) { throw new RuntimeException('Prüfsumme stimmt nicht. Die Archivdatei wurde verändert.'); }
        Audit::log('offer.pdf.archive.downloaded',$actorId,'offer',(string)$doc['offer_id'],['document_id'=>$documentId,'event'=>$doc['archive_event']]);
        return [$doc, $binary];
    }
}
