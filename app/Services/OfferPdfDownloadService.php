<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use Throwable;
use RuntimeException;

final class OfferPdfDownloadService
{
    public function downloadLogPage(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); $pdo=Database::pdo();
        $offerId=(int)($_GET['id'] ?? 0);
        try {
            if ($offerId <= 0) { throw new RuntimeException('Angebot fehlt.'); }
            $st=$pdo->prepare('SELECT o.id,o.offer_number,o.title,o.status,c.name AS customer_name
                FROM offers o
                JOIN customers c ON c.id=o.customer_id
                WHERE o.id=:id LIMIT 1');
            $st->execute([':id'=>$offerId]);
            $offer=$st->fetch();
            if (!$offer) { throw new RuntimeException('Angebot nicht gefunden.'); }
            $logInstalled=db_table_exists($pdo,'offer_public_pdf_access_log');
            $rows=$logInstalled ? wenzel_offer_public_pdf_access_rows($pdo,$offerId) : [];
            $totalAccessCount=$logInstalled ? wenzel_offer_public_pdf_access_count($pdo,$offerId) : 0;
            $uniqueIpCount=0;
            if($logInstalled){
                $ipCountStmt=$pdo->prepare('SELECT COUNT(DISTINCT client_ip) FROM offer_public_pdf_access_log WHERE offer_id=:offer_id AND client_ip IS NOT NULL AND client_ip<>""');
                $ipCountStmt->execute([':offer_id'=>$offerId]);
                $uniqueIpCount=(int)$ipCountStmt->fetchColumn();
            }
        } catch (Throwable $e) {
            page_start('Download-Protokoll nicht verfügbar','Öffentliche PDF-Zugriffe');
            echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers">Zur Angebotsliste</a></p>';
            page_end(); exit;
        }
    
        $statusOptions=wenzel_offer_status_options($pdo);
        $statusKey=wenzel_offer_status_key((string)($offer['status'] ?? 'draft'));
        $statusLabel=$statusOptions[$statusKey] ?? $statusKey;
        $lastAccess=$rows[0]['created_at'] ?? '';
        $fmtDateTime=static function($value):string{
            $value=trim((string)$value);
            if($value===''){return '—';}
            $ts=strtotime($value);
            return $ts?date('d.m.Y H:i:s',$ts):$value;
        };
        $fmtBytes=static function($value):string{
            $bytes=max(0,(int)$value);
            return $bytes>=1048576?number_format($bytes/1048576,2,',','.').' MB':number_format($bytes/1024,1,',','.').' KB';
        };
    
        echo (new \App\Views\ViewRenderer())->render('offers/download-log', get_defined_vars());
        exit;
    }

    public function downloadArchive(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready(); $pdo=Database::pdo();
        $documentId=(int)($_GET['id'] ?? 0);
        try {
            if ($documentId <= 0 || !db_table_exists($pdo,'offer_documents')) { throw new RuntimeException('PDF-Archivstand nicht gefunden.'); }
            $cols=db_table_columns($pdo,'offer_documents');
            if (!isset($cols['archive_event'])) { throw new RuntimeException('Migration 174_offer_pdf_archives.sql wurde noch nicht ausgeführt.'); }
            $st=$pdo->prepare('SELECT * FROM offer_documents WHERE id=:id AND document_type="pdf" AND archive_event IS NOT NULL LIMIT 1');
            $st->execute([':id'=>$documentId]); $doc=$st->fetch();
            if (!$doc) { throw new RuntimeException('PDF-Archivstand nicht gefunden.'); }
            $relative=ltrim(str_replace('\\','/',(string)$doc['file_path']),'/');
            $projectRoot=realpath(dirname(__DIR__,2));
            $absolute=realpath(dirname(__DIR__,2).'/'.$relative);
            $archiveRoot=realpath(wenzel_offer_pdf_archive_root());
            if (!$projectRoot || !$absolute || !$archiveRoot || !str_starts_with($absolute,$archiveRoot.DIRECTORY_SEPARATOR) || !is_file($absolute)) { throw new RuntimeException('Archivdatei ist am Host nicht verfügbar.'); }
            $binary=file_get_contents($absolute);
            if (!is_string($binary) || !str_starts_with($binary,'%PDF')) { throw new RuntimeException('Archivdatei ist beschädigt.'); }
            $expected=trim((string)($doc['sha256'] ?? ''));
            if ($expected !== '' && !hash_equals($expected,hash('sha256',$binary))) { throw new RuntimeException('Prüfsumme stimmt nicht. Die Archivdatei wurde verändert.'); }
            Audit::log('offer.pdf.archive.downloaded',current_user_id(),'offer',(string)$doc['offer_id'],['document_id'=>$documentId,'event'=>$doc['archive_event']]);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="'.addslashes((string)$doc['file_name']).'"');
            header('Content-Length: '.strlen($binary));
            header('X-Content-Type-Options: nosniff');
            echo $binary; exit;
        } catch (Throwable $e) {
            page_start('PDF-Originalstand nicht verfügbar','Archivierter Angebotsstand');
            echo '<div class="uk-alert-danger" uk-alert>'.e($e->getMessage()).'</div><p><a class="uk-button uk-button-default" href="/admin/offers">Zur Angebotsliste</a></p>';
            page_end(); exit;
        }
    }

    public function downloadCurrent(): void
    {
        require_login(); Auth::requirePermission('offers.view'); require_offers_ready();
        $id = (int)($_GET['id'] ?? 0);
        try {
            [$offerFull, $filename, $pdf] = wenzel_offer_pdf_binary_for_mail($id);
            wenzel_mark_offer_pdf_downloaded($id);
            Audit::log('offer.pdf.downloaded', current_user_id(), 'offer', (string)$id, ['filename'=>$filename]);
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="'.addslashes($filename).'"');
            header('Content-Length: '.strlen($pdf));
            echo $pdf;
            exit;
        } catch (Throwable $e) {
            page_start('PDF-Download fehlgeschlagen', 'Das Angebot konnte nicht als PDF heruntergeladen werden.');
            echo '<div class="uk-alert-danger" uk-alert><strong>PDF-Download fehlgeschlagen.</strong><br>'.e($e->getMessage()).'</div>';
            echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$id.'">Zurück zum Angebot</a></p>';
            page_end(); exit;
        }
    }
}
