<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use Throwable;

final class OfferEditLockService
{
    public static function hasDelivery(array $offer): bool {
        foreach (['delivered_at','sent_at','downloaded_at','customer_response_at'] as $col) {
            $v = trim((string)($offer[$col] ?? ''));
            if ($v !== '' && $v !== '0000-00-00 00:00:00') { return true; }
        }
        return in_array(strtolower((string)($offer['status'] ?? '')), ['sent','accepted','rejected','versendet','gesendet'], true);
    }

    public static function deliveryTimestamp(array $offer): string {
        $max = '';
        foreach (['delivered_at','sent_at','downloaded_at','customer_response_at'] as $col) {
            $v = trim((string)($offer[$col] ?? ''));
            if ($v !== '' && $v !== '0000-00-00 00:00:00' && ($max === '' || strcmp($v, $max) > 0)) {
                $max = $v;
            }
        }
        return $max;
    }

    public static function isSentUnlocked(array $offer): bool {
        if (!self::hasDelivery($offer)) { return true; }
        $unlock = trim((string)($offer['sent_edit_unlocked_at'] ?? ''));
        if ($unlock === '' || $unlock === '0000-00-00 00:00:00') { return false; }
        $delivery = self::deliveryTimestamp($offer);
        if ($delivery === '') {
            return in_array(strtolower((string)($offer['status'] ?? '')), ['sent','accepted','rejected','versendet','gesendet'], true);
        }
        return strcmp($unlock, $delivery) >= 0;
    }

    public static function isSentLocked(array $offer): bool {
        return self::hasDelivery($offer) && !self::isSentUnlocked($offer);
    }

    public static function reason(array $offer): string {
        $status = OfferStatusService::key((string)($offer['status'] ?? 'draft'));
        if (OfferStatusService::isEditLocked($status)) {
            $options = [
                'review'=>'In Prüfung',
                'approval_pending'=>'Warte auf Freigabe',
                'sent'=>'Gesendet',
                'accepted'=>'Angenommen',
                'rejected'=>'Abgelehnt',
                'expired'=>'Abgelaufen',
                'cancelled'=>'Storniert',
                'archived'=>'Archiviert',
            ];
            // Sperre ist je Status einstellbar: auch Status außerhalb der festen Liste lesbar benennen.
            if (!isset($options[$status])) { foreach (OfferStatusService::defaults() as $row) { if ($row[0] === $status) { $options[$status] = $row[1]; } } }
            return 'Status „'.($options[$status] ?? $status).'“';
        }
        if (self::isSentLocked($offer)) { return 'bereits an den Kunden übermittelt'; }
        return '';
    }

    public static function isLocked(array $offer): bool {
        return OfferStatusService::isEditLocked((string)($offer['status'] ?? 'draft')) || self::isSentLocked($offer);
    }

    public static function unlock(PDO $pdo, int $offerId, ?int $userId): void {
        if ($offerId <= 0) { return; }
        OfferEditSchemaService::ensure($pdo);
        try {
            $sets = [];
            $params = [':id'=>$offerId];
            if (OfferEditSchemaService::hasColumn($pdo, 'sent_edit_unlocked_at')) { $sets[] = 'sent_edit_unlocked_at=NOW()'; }
            if (OfferEditSchemaService::hasColumn($pdo, 'sent_edit_unlocked_by')) { $sets[] = 'sent_edit_unlocked_by=:uid'; $params[':uid'] = $userId; }
            if (OfferEditSchemaService::hasColumn($pdo, 'updated_at')) { $sets[] = 'updated_at=NOW()'; }
            if (!$sets) { return; }
            $pdo->prepare('UPDATE offers SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
            Audit::log('offer.sent_edit_unlocked', $userId, 'offer', (string)$offerId, ['until_next_customer_send'=>true]);
        } catch (Throwable $e) {
            error_log('sent edit unlock failed: '.$e->getMessage());
        }
    }

    public static function blockIsLocked(PDO $pdo, int $offerId): bool {
        if ($offerId <= 0) { return false; }
        try {
            OfferEditSchemaService::ensure($pdo);
            $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$offerId]);
            $offer = $stmt->fetch();
            return $offer ? self::isLocked($offer) : false;
        } catch (Throwable $e) { return false; }
    }

    public static function warningOffer(PDO $pdo, int $offerId): array
    {
        try {
            $statement = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
            $statement->execute([':id'=>$offerId]);
            return $statement->fetch() ?: [];
        } catch (Throwable) { return []; }
    }
}
