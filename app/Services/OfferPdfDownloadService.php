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
    
        $statusOptions=\App\Services\OfferStatusService::options($pdo);
        $statusKey=\App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        $statusLabel=$statusOptions[$statusKey] ?? $statusKey;
        foreach ($rows as &$row) {
            $row['status_before_key'] = OfferStatusService::key(trim((string)($row['status_before'] ?? '')));
            $row['status_after_key'] = OfferStatusService::key(trim((string)($row['status_after'] ?? '')));
        }
        unset($row);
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

}
