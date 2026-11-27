<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;
use App\Auth\WebAuthn;
use App\Core\Audit;
final class DevicePairingService
{
    public static function invitation(PDO $pdo, string $token): ?array
    {
        DevicePairingSchemaService::ensure($pdo);
        if ($token === '') { return null; }
        $stmt = $pdo->prepare('SELECT t.*, u.id AS user_id, u.username, u.email, u.name FROM device_pairing_invites t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash LIMIT 1');
        $stmt->execute([':hash'=>hash('sha256', $token)]);
        return $stmt->fetch() ?: null;
    }
    public static function valid(?array $invite): bool
    {
        return $invite && empty($invite['used_at']) && empty($invite['revoked_at']) && strtotime((string)$invite['expires_at']) >= time();
    }
    public static function pageData(PDO $pdo, string $token, array &$state, array $server = []): array
    {
        $invite = self::invitation($pdo, $token);
        $tokenHash = $token !== '' ? hash('sha256', $token) : '';
        $validInvite = self::valid($invite);
    $optionsJson = '';
    if ($validInvite) {
        $existingIds = [];
        // Geräte sind je Domain registriert (Migration 531); der Link registriert für die aufgerufene Domain.
        $rpId = WebAuthn::relyingPartyId($pdo, $server);
        [$rpWhere, $rpParams] = WebAuthn::rpCondition($pdo, $rpId);
        $existingStmt = $pdo->prepare('SELECT credential_id FROM user_webauthn_credentials WHERE user_id=? AND revoked_at IS NULL AND ' . $rpWhere);
        $existingStmt->execute(array_merge([(int)$invite['user_id']], $rpParams));
        foreach ($existingStmt->fetchAll(PDO::FETCH_COLUMN) as $cid) { $existingIds[] = $cid; }

        $challenge = WebAuthn::newChallenge();
        $state['device_pairing_challenge'] = $challenge;
        $state['device_pairing_token_hash'] = $tokenHash;
        $state['device_pairing_rp_id'] = $rpId;
        $options = WebAuthn::buildRegistrationOptions([
            'id' => (int)$invite['user_id'],
            'username' => $invite['username'],
            'email' => $invite['email'],
            'name' => $invite['name'],
        ], $existingIds, $challenge, $rpId);
        $optionsJson = json_encode($options);
    }

        return compact('invite', 'validInvite', 'optionsJson');
    }
    public static function register(PDO $pdo, string $token, array $body, array $server, array &$state): array
    {
        $invite = self::invitation($pdo, $token);
        $tokenHash = $token !== '' ? hash('sha256', $token) : '';
        if (!self::valid($invite)) { return ['status'=>410, 'ok'=>false, 'error'=>'Der Registrierungslink ist ungültig, bereits verwendet oder abgelaufen.']; }
        $rpId = WebAuthn::relyingPartyId($pdo, $server);
        if (empty($state['device_pairing_challenge']) || ($state['device_pairing_token_hash'] ?? '') !== $tokenHash
            || !hash_equals((string)($state['device_pairing_rp_id'] ?? WebAuthn::rpId()), $rpId)) {
            return ['status'=>400, 'ok'=>false, 'error'=>'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.'];
        }
        $credential = is_array($body['credential'] ?? null) ? $body['credential'] : null;
        if (!$credential) { return ['status'=>400, 'ok'=>false, 'error'=>'Keine Anmeldedaten empfangen.']; }
        try {
            $result = WebAuthn::verifyRegistration($credential, (string)$state['device_pairing_challenge'], $rpId);
            $scoped = WebAuthn::domainScoped($pdo);
            $ua = (string)($server['HTTP_USER_AGENT'] ?? '');
            $deviceType = 'unknown';
            if (preg_match('/iPad|Tablet/i', $ua)) { $deviceType = 'tablet'; }
            elseif (preg_match('/iPhone|Android.*Mobile|Mobile/i', $ua)) { $deviceType = 'mobile'; }
            elseif (preg_match('/Macintosh|Windows|Linux/i', $ua)) { $deviceType = 'laptop'; }

            $attachment = (string)($credential['authenticatorAttachment'] ?? '');
            $attachment = in_array($attachment, ['platform', 'cross-platform'], true) ? $attachment : null;
            $transports = is_array($credential['response']['transports'] ?? null) ? array_values(array_filter(array_map('strval', $credential['response']['transports']))) : [];

            $pdo->beginTransaction();
            $claim = $pdo->prepare('UPDATE device_pairing_invites SET used_at=NOW(), updated_at=NOW() WHERE id=:id AND used_at IS NULL AND revoked_at IS NULL AND expires_at>=NOW()');
            $claim->execute([':id'=>(int)$invite['id']]);
            if ($claim->rowCount() !== 1) { throw new RuntimeException('Der Registrierungslink ist ungültig, bereits verwendet oder abgelaufen.'); }
            $pdo->prepare('INSERT INTO user_webauthn_credentials (user_id, credential_id, public_key, sign_count, name, device_type, aaguid, authenticator_attachment, transports, user_agent, registered_ip, ' . ($scoped ? 'rp_id, ' : '') . 'created_at, updated_at) VALUES (:uid,:cid,:pk,:sc,:name,:dtype,:aaguid,:attachment,:transports,:ua,:ip,' . ($scoped ? ':rp,' : '') . 'NOW(),NOW())')
                ->execute(($scoped ? [':rp' => WebAuthn::storedRpId($rpId)] : []) + [
                    ':uid' => (int)$invite['user_id'],
                    ':cid' => $result['credentialId'],
                    ':pk' => $result['publicKeyPem'],
                    ':sc' => $result['signCount'],
                    ':name' => (string)($invite['device_label'] ?: ('Gerät vom ' . date('d.m.Y'))),
                    ':dtype' => $deviceType,
                    ':aaguid' => $result['aaguid'],
                    ':attachment' => $attachment,
                    ':transports' => $transports ? json_encode($transports) : null,
                    ':ua' => $ua !== '' ? $ua : null,
                    ':ip' => $server['REMOTE_ADDR'] ?? null,
                ]);

            $pdo->commit();
            unset($state['device_pairing_challenge'], $state['device_pairing_token_hash'], $state['device_pairing_rp_id']);
            Audit::log('device.paired', (int)$invite['user_id'], 'user', (string)$invite['user_id'], ['device_type' => $deviceType]);
            return ['ok'=>true, 'redirect'=>'/system/login/?device_paired=1'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            Audit::log('device.pairing_failed', null, 'user', (string)($invite['user_id'] ?? ''), ['error'=>$e->getMessage()]);
            return ['status'=>400, 'ok'=>false, 'error'=>'Registrierung fehlgeschlagen: '.$e->getMessage()];
        }
    }
}
