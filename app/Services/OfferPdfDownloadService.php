<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use RuntimeException;

final class OfferPdfDownloadService
{
    public static function pageData(PDO $pdo, int $offerId, ?int $tenantId = null): array
    {
            if ($offerId <= 0) { throw new RuntimeException('Angebot fehlt.'); }
            $st=$pdo->prepare('SELECT o.id,o.customer_id,o.offer_number,o.title,o.status,c.name AS customer_name
                FROM offers o
                JOIN customers c ON c.id=o.customer_id
                WHERE o.id=:id'.($tenantId === null ? '' : ' AND o.tenant_id=:tenant_id AND o.hidden_at IS NULL').' LIMIT 1');
            $st->execute([':id'=>$offerId]+($tenantId === null ? [] : [':tenant_id'=>$tenantId]));
            $offer=$st->fetch();
            if (!$offer) { throw new RuntimeException('Angebot nicht gefunden.'); }
            $logInstalled=\App\Core\DatabaseSchema::tableExists($pdo,'offer_public_pdf_access_log');
            $rows=$logInstalled ? \App\Services\OfferPublicDownloadService::rows($pdo,$offerId,500,$tenantId === null ? null : (int)$offer['customer_id']) : [];
            $totalAccessCount=$logInstalled ? \App\Services\OfferPublicDownloadService::count($pdo,$offerId) : 0;
            $uniqueIpCount=0;
            if($logInstalled){
                $ipCountStmt=$pdo->prepare('SELECT COUNT(DISTINCT client_ip) FROM offer_public_pdf_access_log WHERE offer_id=:offer_id AND client_ip IS NOT NULL AND client_ip<>""');
                $ipCountStmt->execute([':offer_id'=>$offerId]);
                $uniqueIpCount=(int)$ipCountStmt->fetchColumn();
            }
        $statusOptions=\App\Services\OfferStatusService::options($pdo,$tenantId === null);
        $statusOptions['review']=OfferStatusService::label('review');
        $statusKey=\App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        $statusLabel=OfferStatusService::label($statusKey, $statusOptions);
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
    
        return compact('offerId','offer','logInstalled','rows','totalAccessCount','uniqueIpCount','statusOptions','statusLabel','lastAccess','fmtDateTime','fmtBytes');
    }
}
