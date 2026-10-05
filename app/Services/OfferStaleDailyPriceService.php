<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferStaleDailyPriceService
{
    public static function finalStatuses(PDO $pdo): array {
        $final = [];
        foreach (\App\Services\OfferStatusService::defaults() as $status) {
            if ((int)($status[4] ?? 0) !== 1) { continue; }
            $key = \App\Services\OfferStatusService::key((string)($status[0] ?? ''));
            if ($key !== '') { $final[$key] = true; }
        }
        if (DatabaseSchema::tableExists($pdo, 'offer_statuses')) {
            try {
                \App\Services\OfferStatusSchemaService::seed($pdo);
                foreach ($pdo->query('SELECT status_key,label FROM offer_statuses WHERE is_final=1')->fetchAll() ?: [] as $status) {
                    foreach ([(string)($status['status_key'] ?? ''), (string)($status['label'] ?? '')] as $value) {
                        $key = \App\Services\OfferStatusService::key($value);
                        if ($key !== '') { $final[$key] = true; }
                    }
                }
            } catch (Throwable $e) {
                error_log('Final offer statuses could not be loaded for daily-price auto rejection: '.$e->getMessage());
            }
        }
        return $final;
    }

    public static function reasonId(PDO $pdo): int {
        \App\Services\OfferRejectionSchemaService::ensure($pdo);
        $label = 'Keine Rückmeldung';
        $stmt = $pdo->prepare('SELECT id FROM offer_rejection_reasons WHERE LOWER(TRIM(label))=LOWER(:label) ORDER BY is_active DESC,id LIMIT 1');
        $stmt->execute([':label'=>$label]);
        $id = (int)($stmt->fetchColumn() ?: 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE offer_rejection_reasons SET is_active=1,updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
            return $id;
        }
        $insert = $pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,35,1,NOW(),NOW())');
        $insert->execute([':label'=>$label]);
        $stmt->execute([':label'=>$label]);
        return (int)($stmt->fetchColumn() ?: 0);
    }

    public static function process(PDO $pdo, int $limit = 100, ?int $tenant = null): array {
        $result = ['checked'=>0, 'eligible'=>0, 'rejected'=>0, 'not_daily_price'=>0, 'already_final'=>0, 'conflicts'=>0, 'failed'=>0, 'errors'=>[]];
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offers') || !DatabaseSchema::tableExists($pdo, 'offer_block_instances')) { return $result; }
            $limit = max(1, min(500, $limit));
            $deliveryExpr = \App\Services\OfferReminderScheduleService::deliverySql($pdo, 'o');
            if ($deliveryExpr === 'NULL') { return $result; }
            $finalStatuses = self::finalStatuses($pdo);
            $reasonId = 0;
            $update = null;
            $batchSize = max(100, min(500, $limit * 5));
            $offset = 0;
            while ($result['rejected'] < $limit) {
                // In Seiten lesen: Ein LIMIT vor der fachlichen Prüfung blockierte bisher
                // neuere Tagespreisangebote, sobald davor genügend finale oder andere
                // Angebotsarten lagen.
                $stmt = $pdo->query('SELECT o.id,o.offer_number,o.status,'.$deliveryExpr.' AS customer_delivery_at
                    FROM offers o
                    WHERE '.($tenant!==null?'o.tenant_id='.(int)$tenant.' AND ':'').$deliveryExpr.' IS NOT NULL
                      AND '.$deliveryExpr.'<=DATE_SUB(NOW(),INTERVAL 2 DAY)
                    ORDER BY customer_delivery_at,o.id
                    LIMIT '.$batchSize.' OFFSET '.$offset);
                $candidates = $stmt ? ($stmt->fetchAll() ?: []) : [];
                if (!$candidates) { break; }
                $offset += count($candidates);
                foreach ($candidates as $offer) {
                    if ($result['rejected'] >= $limit) { break; }
                $result['checked']++;
                $offerId = (int)($offer['id'] ?? 0);
                $oldStatus = (string)($offer['status'] ?? '');
                $statusKey = \App\Services\OfferStatusService::key($oldStatus);
                if (isset($finalStatuses[$statusKey])) {
                    $result['already_final']++;
                    continue;
                }
                if (!\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)) {
                    $result['not_daily_price']++;
                    continue;
                }
                $result['eligible']++;
                try {
                    if ($reasonId <= 0) { $reasonId = self::reasonId($pdo); }
                    if ($reasonId <= 0) { throw new RuntimeException('Ablehnungsgrund „Keine Rückmeldung“ konnte nicht ermittelt werden.'); }
                    if (!$update) {
                        $update = $pdo->prepare('UPDATE offers
                            SET status="rejected",
                                rejection_reason_id=:reason_id,
                                rejection_reason_label="Keine Rückmeldung",
                                rejection_note="Automatisch nach 2 Tagen ohne finalen Status.",
                                rejected_at=NOW(),
                                rejected_by=NULL,
                                updated_by=NULL,
                                updated_at=NOW()
                            WHERE id=:id AND status=:old_status');
                    }
                    $update->execute([':reason_id'=>$reasonId, ':id'=>$offerId, ':old_status'=>$oldStatus]);
                    if ($update->rowCount() !== 1) {
                        $result['conflicts']++;
                        continue;
                    }
                    $result['rejected']++;
                    Audit::log('offer.status.auto_rejected_no_response', null, 'offer', (string)$offerId, [
                        'from'=>$statusKey,
                        'to'=>'rejected',
                        'reason'=>'Keine Rückmeldung',
                        'customer_delivery_at'=>(string)($offer['customer_delivery_at'] ?? ''),
                        'threshold_days'=>2,
                        'pure_daily_price_offer'=>true,
                    ]);
                } catch (Throwable $offerError) {
                    $result['failed']++;
                    $result['errors'][] = '#'.$offerId.': '.$offerError->getMessage();
                }
                }
                if (count($candidates) < $batchSize) { break; }
            }
        } catch (Throwable $e) {
            $result['failed']++;
            $result['errors'][] = $e->getMessage();
        }
        if (count($result['errors']) > 20) { $result['errors'] = array_slice($result['errors'], 0, 20); }
        return $result;
    }
}
