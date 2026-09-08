<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferPublicDownloadService
{
    public static function track(PDO $pdo, array $offer, string $filename, int $fileSize, array $server): void {
        $offerId = (int)($offer['id'] ?? 0);
        if ($offerId <= 0) { return; }
    
        $pdo->beginTransaction();
        try {
            // Reload under the same lock used by portal decisions; a stale download
            // request must never overwrite an acceptance committed meanwhile.
            $current = $pdo->prepare('SELECT * FROM offers WHERE id=:id FOR UPDATE');
            $current->execute([':id'=>$offerId]);
            $offer = $current->fetch();
            if (!$offer) { $pdo->rollBack(); return; }
        $statusBefore = trim((string)($offer['status'] ?? ''));
        $statusKey = \App\Services\OfferStatusService::key($statusBefore);
        $protectedStatuses = ['accepted', 'rejected', 'change_requested', 'expired', 'cancelled', 'archived', 'viewed'];
        $statusAfter = in_array($statusKey, $protectedStatuses, true) ? $statusBefore : 'downloaded';
    
        $sets = ['status=:status', 'updated_at=NOW()'];
        $updateParams = [':status'=>$statusAfter, ':id'=>$offerId];
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'sent_at')) { $sets[] = 'sent_at=COALESCE(sent_at,NOW())'; }
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at')) { $sets[] = 'delivered_at=COALESCE(delivered_at,NOW())'; }
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'downloaded_at')) { $sets[] = 'downloaded_at=NOW()'; }
        $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute($updateParams);
    
        $limit = static function(mixed $value, int $length): string {
            $value = trim((string)$value);
            return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
        };
        $validIp = static function(mixed $value): string {
            $value = trim((string)$value);
            return filter_var($value, FILTER_VALIDATE_IP) ? $value : '';
        };
        $rawReferrer = $limit($server['HTTP_REFERER'] ?? '', 4000);
        $referrer = '';
        if ($rawReferrer !== '') {
            $referrerParts = parse_url($rawReferrer);
            if (is_array($referrerParts)) {
                $referrer = (isset($referrerParts['scheme']) ? $referrerParts['scheme'].'://' : '')
                    .(string)($referrerParts['host'] ?? '')
                    .(isset($referrerParts['port']) ? ':'.(int)$referrerParts['port'] : '')
                    .(string)($referrerParts['path'] ?? '');
            }
        }
        $requestPath = (string)(parse_url((string)($server['REQUEST_URI'] ?? '/angebot/download'), PHP_URL_PATH) ?: '/angebot/download');
        $clientIp = TrustedNetworkService::resolveClientIp($server);
        $proxyIp = $validIp($server['REMOTE_ADDR'] ?? '');
        $cfCountry = strtoupper($limit($server['HTTP_CF_IPCOUNTRY'] ?? '', 2));
        if (!preg_match('/^[A-Z]{2}$/', $cfCountry)) { $cfCountry = ''; }
    
        $metadata = [
            'accept' => $limit($server['HTTP_ACCEPT'] ?? '', 1000),
            'accept_encoding' => $limit($server['HTTP_ACCEPT_ENCODING'] ?? '', 255),
            'sec_ch_ua' => $limit($server['HTTP_SEC_CH_UA'] ?? '', 500),
            'sec_ch_ua_mobile' => $limit($server['HTTP_SEC_CH_UA_MOBILE'] ?? '', 20),
            'sec_ch_ua_platform' => $limit($server['HTTP_SEC_CH_UA_PLATFORM'] ?? '', 100),
            'sec_fetch_site' => $limit($server['HTTP_SEC_FETCH_SITE'] ?? '', 50),
            'sec_fetch_mode' => $limit($server['HTTP_SEC_FETCH_MODE'] ?? '', 50),
            'sec_fetch_dest' => $limit($server['HTTP_SEC_FETCH_DEST'] ?? '', 50),
            'dnt' => $limit($server['HTTP_DNT'] ?? '', 10),
            'server_protocol' => $limit($server['SERVER_PROTOCOL'] ?? '', 30),
        ];
        $metadata = array_filter($metadata, static fn(string $value): bool => $value !== '');
    
        if (DatabaseSchema::tableExists($pdo, 'offer_public_pdf_access_log')) {
            $stmt = $pdo->prepare('INSERT INTO offer_public_pdf_access_log
                (offer_id,customer_id,customer_contact_id,client_ip,proxy_ip,user_agent,accept_language,referrer,request_method,request_path,cf_ray,cf_country,filename,file_size,status_before,status_after,metadata_json,created_at)
                VALUES
                (:offer_id,:customer_id,:customer_contact_id,:client_ip,:proxy_ip,:user_agent,:accept_language,:referrer,:request_method,:request_path,:cf_ray,:cf_country,:filename,:file_size,:status_before,:status_after,:metadata_json,NOW())');
            $stmt->execute([
                ':offer_id'=>$offerId,
                ':customer_id'=>(int)($offer['customer_id'] ?? 0) ?: null,
                ':customer_contact_id'=>(int)($offer['customer_contact_id'] ?? 0) ?: null,
                ':client_ip'=>$clientIp !== '' ? $clientIp : null,
                ':proxy_ip'=>$proxyIp !== '' ? $proxyIp : null,
                ':user_agent'=>$limit($server['HTTP_USER_AGENT'] ?? '', 1000) ?: null,
                ':accept_language'=>$limit($server['HTTP_ACCEPT_LANGUAGE'] ?? '', 255) ?: null,
                ':referrer'=>$limit($referrer, 1000) ?: null,
                ':request_method'=>$limit($server['REQUEST_METHOD'] ?? 'GET', 10) ?: 'GET',
                ':request_path'=>$limit($requestPath, 255) ?: '/angebot/download',
                ':cf_ray'=>$limit($server['HTTP_CF_RAY'] ?? '', 100) ?: null,
                ':cf_country'=>$cfCountry !== '' ? $cfCountry : null,
                ':filename'=>$limit($filename, 255) ?: null,
                ':file_size'=>max(0, $fileSize),
                ':status_before'=>$statusBefore !== '' ? $limit($statusBefore, 40) : null,
                ':status_after'=>$limit($statusAfter, 40),
                ':metadata_json'=>$metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]);
        }
    
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
        Audit::log('offer.public_pdf.opened', null, 'offer', (string)$offerId, [
            'client_ip'=>$clientIp,
            'status_before'=>$statusBefore,
            'status_after'=>$statusAfter,
            'filename'=>$filename,
            'file_size'=>max(0, $fileSize),
        ]);
        \App\Services\OfferReminderScheduleService::schedule($pdo, $offerId);
    }

    public static function count(PDO $pdo, int $offerId): int {
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'offer_public_pdf_access_log')) { return 0; }
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'offer_public_pdf_access_log', 'offer_id')) { return 0; }
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_public_pdf_access_log WHERE offer_id=:offer_id');
            $stmt->execute([':offer_id'=>$offerId]);
            return (int)$stmt->fetchColumn();
        } catch (Throwable $e) {
            error_log('Offer public PDF access count failed: '.$e->getMessage());
            return 0;
        }
    }

    public static function rows(PDO $pdo, int $offerId, int $limit = 500): array {
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'offer_public_pdf_access_log')) { return []; }
        $limit = max(1, min(1000, $limit));
        $stmt = $pdo->prepare('SELECT l.*,
                cc.title AS contact_title,
                cc.first_name AS contact_first_name,
                cc.last_name AS contact_last_name,
                cc.email AS contact_email
            FROM offer_public_pdf_access_log l
            LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id
            WHERE l.offer_id=:offer_id
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT '.$limit);
        $stmt->execute([':offer_id'=>$offerId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function markDownloaded(PDO $pdo, int $offerId, ?int $actorId): void {
        $hasDeliveredAt = DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at');
        $hasDownloadedAt = DatabaseSchema::hasColumn($pdo, 'offers', 'downloaded_at');
        $sets = ['status=IF(status="accepted",status,"sent")', 'sent_at=COALESCE(sent_at,NOW())', 'updated_by=:uid', 'updated_at=NOW()'];
        if ($hasDeliveredAt) { $sets[] = 'delivered_at=COALESCE(delivered_at,NOW())'; }
        if ($hasDownloadedAt) { $sets[] = 'downloaded_at=NOW()'; }
        $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':uid'=>$actorId, ':id'=>$offerId]);
        \App\Services\OfferReminderScheduleService::schedule($pdo, $offerId);
    }
}
