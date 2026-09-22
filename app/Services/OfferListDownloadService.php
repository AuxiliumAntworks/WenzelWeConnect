<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

final class OfferListDownloadService
{
    /** Enrich only the already authorized, displayed offers; no persistent writes. */
    public function enrich(PDO $pdo, array $offers): array
    {
        $ids = [];
        foreach ($offers as $offer) {
            if (OfferStatusService::key((string)($offer['status'] ?? '')) === 'downloaded' && (int)($offer['id'] ?? 0) > 0) {
                $ids[(int)$offer['id']] = (int)$offer['id'];
            }
        }
        if (!$ids || !DatabaseSchema::tableExists($pdo, 'offer_public_pdf_access_log')) { return $offers; }
        $stmt = $pdo->prepare('SELECT offer_id, MAX(created_at) AS last_download_at FROM offer_public_pdf_access_log
            WHERE offer_id IN ('.implode(',', array_fill(0, count($ids), '?')).') GROUP BY offer_id');
        $stmt->execute(array_values($ids));
        $latest = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($offers as &$offer) {
            $loggedAt = $latest[(int)($offer['id'] ?? 0)] ?? null;
            if ($loggedAt && $loggedAt > (string)($offer['downloaded_at'] ?? '')) {
                $offer['downloaded_at'] = $loggedAt;
            }
        }
        unset($offer);
        return $offers;
    }
}
