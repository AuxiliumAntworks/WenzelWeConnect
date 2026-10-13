<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class OfferSpotDispatcherShowReference
{
    public static function userId(PDO $pdo, int $offerId, bool $ensureSchema = true): int {
        if ($offerId <= 0) { return 0; }
        if ($ensureSchema) { \App\Services\OfferSpotDispatcherSchemaService::ensure($pdo); }
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'spot_dispatcher_user_id')) { return 0; }
        try {
            $stmt = $pdo->prepare('SELECT spot_dispatcher_user_id FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$offerId]);
            return max(0, (int)$stmt->fetchColumn());
        } catch (Throwable) { return 0; }
    }

    public static function save(PDO $pdo, int $offerId, int $dispatcherUserId): void {
        if ($offerId <= 0) { return; }
        \App\Services\OfferSpotDispatcherSchemaService::ensure($pdo);
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'spot_dispatcher_user_id')) { return; }
        $pdo->prepare('UPDATE offers SET spot_dispatcher_user_id=:dispatcher_user_id, updated_at=NOW() WHERE id=:id')->execute([
            ':dispatcher_user_id'=>$dispatcherUserId > 0 ? $dispatcherUserId : null,
            ':id'=>$offerId,
        ]);
    }

    public static function recipients(PDO $pdo, int $offerId, bool $ensureSchema = true): array {
        if ($offerId <= 0) { return []; }
        $userIds = [];
        $storedUserId = \App\Services\OfferSpotDispatcherShowReference::userId($pdo, $offerId, $ensureSchema);
        if ($storedUserId > 0) { $userIds[$storedUserId] = true; }

        // Rückwärtskompatibilität für Bausteine, die bereits vor der angebotsweiten
        // Spalte gespeichert wurden oder während einer noch offenen Migration laufen.
        if (!$userIds && DatabaseSchema::tableExists($pdo, 'offer_block_instances')) {
            try {
                $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE offer_id=:offer_id AND COALESCE(is_enabled,1)=1');
                $stmt->execute([':offer_id'=>$offerId]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $raw) {
                    $data = json_decode((string)$raw, true);
                    $userId = is_array($data) ? (int)($data['spot_dispatcher_user_id'] ?? 0) : 0;
                    if ($userId > 0) { $userIds[$userId] = true; }
                }
            } catch (Throwable $e) { error_log('Offer spot dispatcher block fallback failed: '.$e->getMessage()); }
        }
        if (!$userIds && DatabaseSchema::tableExists($pdo, 'spot_price_requests')) {
            try {
                $stmt = $pdo->prepare('SELECT id, responded_by FROM spot_price_requests
                    WHERE offer_id=:offer_id AND status_code="answered"
                    ORDER BY responded_at DESC, updated_at DESC, id DESC LIMIT 1');
                $stmt->execute([':offer_id'=>$offerId]);
                $request = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $respondedBy = (int)($request['responded_by'] ?? 0);
                if ($respondedBy > 0) {
                    $userIds[$respondedBy] = true;
                } elseif ((int)($request['id'] ?? 0) > 0 && DatabaseSchema::tableExists($pdo, 'spot_price_request_dispatchers')) {
                    $dispatcherStmt = $pdo->prepare('SELECT user_id FROM spot_price_request_dispatchers WHERE request_id=:request_id ORDER BY id LIMIT 1');
                    $dispatcherStmt->execute([':request_id'=>(int)$request['id']]);
                    $fallbackUserId = (int)$dispatcherStmt->fetchColumn();
                    if ($fallbackUserId > 0) { $userIds[$fallbackUserId] = true; }
                }
            } catch (Throwable $e) { error_log('Offer spot dispatcher request fallback failed: '.$e->getMessage()); }
        }
        if (!$userIds) { return []; }

        try {
            $ids = array_map('intval', array_keys($userIds));
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id IN ('.$placeholders.') AND COALESCE(status,"active") IN ("active","invited")');
            $stmt->execute($ids);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Offer spot dispatcher recipients failed: '.$e->getMessage());
            return [];
        }
    }
}
