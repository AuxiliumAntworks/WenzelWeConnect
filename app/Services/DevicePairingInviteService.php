<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use DateTimeImmutable;
use App\Core\Audit;

final class DevicePairingInviteService
{
    public static function create(?int $actorId, PDO $pdo, int $userId, string $deviceLabel = '', array $server = []): string {
        \App\Services\DevicePairingSchemaService::ensure($pdo);
        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable('+24 hours'))->format('Y-m-d H:i:s');
        $pdo->prepare('UPDATE device_pairing_invites SET revoked_at=COALESCE(revoked_at, NOW()), updated_at=NOW() WHERE user_id=:uid AND used_at IS NULL AND revoked_at IS NULL')
            ->execute([':uid' => $userId]);
        $pdo->prepare('INSERT INTO device_pairing_invites (user_id, token_hash, device_label, created_by, expires_at, created_at, updated_at) VALUES (:uid,:hash,:label,:created_by,:expires_at,NOW(),NOW())')
            ->execute([':uid' => $userId, ':hash' => $tokenHash, ':label' => $deviceLabel !== '' ? $deviceLabel : null, ':created_by' => $actorId, ':expires_at' => $expiresAt]);
        Audit::log('device.pairing_invite_created', $actorId, 'user', (string)$userId, ['expires_at' => $expiresAt, 'device_label' => $deviceLabel]);
        return \App\Services\ApplicationUrlService::absoluteAdmin($server, '/system/device-pairing?token=' . rawurlencode($rawToken));
    }
}
