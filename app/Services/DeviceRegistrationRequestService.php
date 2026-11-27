<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Auth\WebAuthn;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/** Pending, account-bound keys require an explicit live Sysadmin decision. */
final class DeviceRegistrationRequestService
{
    private const SESSION_KEY = 'device_registration_request';

    /** Start authentication only; no account or device is approved here. */
    public static function loginTarget(PDO $pdo, array $server): string
    {
        if (!self::available($pdo)) { throw new DomainException('Geräteanträge sind noch nicht eingerichtet.'); }
        if (!self::networkAllowed($server)) {
            throw new DomainException('Geräteanträge sind nur in einem vertrauenswürdigen Netzwerk möglich.');
        }
        return MicrosoftLoginConfig::isEnabled($pdo)
            ? '/system/login/microsoft/start'
            : '/system/login/password/';
    }

    public static function available(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'device_registration_requests')
            && DatabaseSchema::tableExists($pdo, 'device_registration_request_events');
    }

    public static function networkAllowed(array $server): bool
    {
        return TrustedNetworkService::isTrusted(TrustedNetworkService::resolveClientIp($server));
    }

    public static function mayManage(PDO $pdo, array $session): bool
    {
        return !empty($session['2fa_passed']) && empty($session['superadmin_impersonation_origin_user_id'])
            && empty($session['superadmin_view_role_id']) && empty($session['browser_test_access_id'])
            && SysadminAccess::allows($pdo, (int)($session['user_id'] ?? 0));
    }

    public static function applicant(PDO $pdo, array $session, array $server, bool $lock = false): array
    {
        if (empty($session['2fa_passed']) || !empty($session['superadmin_impersonation_origin_user_id'])
            || !empty($session['browser_test_access_id']) || !self::networkAllowed($server)) {
            throw new DomainException('Geräteanträge sind nur nach eigener Anmeldung in einem vertrauenswürdigen Netzwerk möglich.');
        }
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=? AND status=\'active\''.($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)($session['user_id'] ?? 0)]);
        $user = $stmt->fetch();
        if (!$user || !empty($user['deleted_at'])) { throw new DomainException('Das Benutzerkonto ist nicht aktiv.'); }
        return $user;
    }

    public static function options(PDO $pdo, array &$session, array $server, string $label): array
    {
        $user = self::applicant($pdo, $session, $server);
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 150 || preg_match('/[\x00-\x1f\x7f]/u', $label)) {
            throw new DomainException('Bitte eine Gerätebezeichnung mit höchstens 150 Zeichen eingeben.');
        }
        $rpId = WebAuthn::relyingPartyId($pdo, $server);
        [$rpWhere, $rpParams] = WebAuthn::rpCondition($pdo, $rpId);
        $ids = $pdo->prepare('SELECT credential_id FROM user_webauthn_credentials WHERE user_id=? AND revoked_at IS NULL AND '.$rpWhere.' UNION ALL SELECT credential_id FROM device_registration_requests WHERE user_id=? AND status=\'pending\' AND expires_at>NOW() AND '.$rpWhere);
        $ids->execute(array_merge([(int)$user['id']], $rpParams, [(int)$user['id']], $rpParams));
        $challenge = WebAuthn::newChallenge();
        $session[self::SESSION_KEY] = ['user_id'=>(int)$user['id'], 'challenge'=>$challenge, 'label'=>$label, 'expires'=>time()+600, 'rp_id'=>$rpId];
        return WebAuthn::buildRegistrationOptions($user, $ids->fetchAll(PDO::FETCH_COLUMN), $challenge, $rpId);
    }

    public static function submit(PDO $pdo, array &$session, array $server, array $credential): int
    {
        $user = self::applicant($pdo, $session, $server);
        $ceremony = $session[self::SESSION_KEY] ?? [];
        unset($session[self::SESSION_KEY]);
        $rpId = WebAuthn::relyingPartyId($pdo, $server);
        if (($ceremony['user_id'] ?? 0) !== (int)$user['id'] || ($ceremony['expires'] ?? 0) < time()
            || !hash_equals((string)($ceremony['rp_id'] ?? WebAuthn::rpId()), $rpId)) {
            throw new DomainException('Die Gerätebestätigung ist abgelaufen. Bitte den Antrag erneut starten.');
        }
        $scoped = WebAuthn::domainScoped($pdo);
        try { $key = WebAuthn::verifyRegistration($credential, (string)$ceremony['challenge'], $rpId); }
        catch (Throwable $error) { throw new DomainException('Die Gerätebestätigung ist ungültig. Bitte den Antrag erneut starten.', 0, $error); }
        if ($key['credentialId'] === '' || strlen($key['credentialId']) > 512) {
            throw new DomainException('Dieser Geräteschlüssel wird von der vorhandenen Geräteverwaltung nicht unterstützt.');
        }
        $attachment = (string)($credential['authenticatorAttachment'] ?? '');
        $transportInput = $credential['response']['transports'] ?? [];
        $transports = is_array($transportInput) ? array_values(array_intersect(['usb','nfc','ble','internal','hybrid','smart-card'], $transportInput)) : [];
        $pdo->beginTransaction();
        try {
            self::applicant($pdo, $session, $server, true); // Serializes per-account limits and account deactivation.
            $count = $pdo->prepare('SELECT COUNT(*) FROM device_registration_requests WHERE user_id=? AND created_at>=DATE_SUB(NOW(), INTERVAL 1 DAY)');
            $count->execute([(int)$user['id']]);
            if ((int)$count->fetchColumn() >= 5) { throw new DomainException('Für dieses Konto wurden heute bereits fünf Geräteanträge gestellt. Bitte später erneut versuchen.'); }
            $duplicate = $pdo->prepare('SELECT 1 FROM user_webauthn_credentials WHERE credential_id=? LIMIT 1');
            $duplicate->execute([$key['credentialId']]);
            if ($duplicate->fetchColumn()) { throw new DomainException('Dieser Geräteschlüssel ist bereits registriert.'); }
            $insert = $pdo->prepare('INSERT INTO device_registration_requests (user_id,device_label,credential_hash,credential_id,public_key,sign_count,aaguid,authenticator_attachment,transports,user_agent,requested_ip,'.($scoped?'rp_id,':'').'created_at,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,'.($scoped?'?,':'').'NOW(),DATE_ADD(NOW(), INTERVAL 7 DAY))');
            $values = [(int)$user['id'], $ceremony['label'], hash('sha256',$key['credentialId']), $key['credentialId'], $key['publicKeyPem'], $key['signCount'], $key['aaguid'], in_array($attachment,['platform','cross-platform'],true)?$attachment:null, json_encode($transports), mb_substr((string)($server['HTTP_USER_AGENT'] ?? ''),0,500), TrustedNetworkService::resolveClientIp($server)];
            if ($scoped) { $values[] = WebAuthn::storedRpId($rpId); }
            $insert->execute($values);
            $id = self::insertId($pdo, 'device_registration_requests');
            self::event($pdo, $id, (int)$user['id'], 'requested');
            $pdo->commit();
            return $id;
        } catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }

    public static function ownRequests(PDO $pdo, int $userId): array
    {
        $stmt = $pdo->prepare('SELECT id,device_label,status,created_at,expires_at,decided_at FROM device_registration_requests WHERE user_id=? ORDER BY id DESC LIMIT 20');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function queue(PDO $pdo, array $session, int $page = 1): array
    {
        if (!self::mayManage($pdo,$session)) { throw new DomainException('Nur ein aktiver Sysadmin darf Geräteanträge verwalten.'); }
        $offset = (max(1,$page)-1)*50;
        return $pdo->query('SELECT r.id,r.user_id,r.device_label,r.requested_ip,r.user_agent,r.created_at,r.expires_at,u.name,u.email,u.status AS user_status FROM device_registration_requests r JOIN users u ON u.id=r.user_id WHERE r.status=\'pending\' AND r.expires_at>NOW() ORDER BY r.id LIMIT 51 OFFSET '.$offset)->fetchAll();
    }

    public static function decide(PDO $pdo, array $session, int $id, string $decision): void
    {
        if (!in_array($decision,['approved','rejected'],true) || !self::mayManage($pdo,$session)) {
            throw new DomainException('Nur ein aktiver Sysadmin darf Geräteanträge freigeben oder ablehnen.');
        }
        $actor = (int)$session['user_id'];
        $pdo->beginTransaction();
        try {
            if (!SysadminAccess::allows($pdo,$actor,true)) { throw new DomainException('Die Sysadmin-Berechtigung ist nicht mehr gültig.'); }
            $stmt = $pdo->prepare('SELECT * FROM device_registration_requests WHERE id=? AND status=\'pending\' AND expires_at>NOW() FOR UPDATE');
            $stmt->execute([$id]); $request = $stmt->fetch();
            if (!$request) { throw new DomainException('Der Antrag wurde bereits bearbeitet oder ist abgelaufen.'); }
            $target = $pdo->prepare('SELECT * FROM users WHERE id=? FOR UPDATE');
            $target->execute([(int)$request['user_id']]); $user = $target->fetch();
            if (!$user || $user['status'] !== 'active' || !empty($user['deleted_at'])) { throw new DomainException('Das Benutzerkonto ist nicht aktiv.'); }
            $credentialId = null;
            if ($decision === 'approved') {
                $ua = (string)$request['user_agent'];
                $type = preg_match('/iPad|Tablet/i',$ua) ? 'tablet' : (preg_match('/iPhone|Android.*Mobile|Mobile/i',$ua) ? 'mobile' : (preg_match('/Macintosh|Windows|Linux/i',$ua) ? 'laptop' : 'unknown'));
                // Die Domain des Antrags geht unverändert auf das Gerät über (Migration 531).
                $scoped = array_key_exists('rp_id', $request) && WebAuthn::domainScoped($pdo);
                $insert = $pdo->prepare('INSERT INTO user_webauthn_credentials (user_id,credential_id,public_key,sign_count,name,device_type,aaguid,authenticator_attachment,transports,user_agent,registered_ip,'.($scoped?'rp_id,':'').'created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,'.($scoped?'?,':'').'NOW(),NOW())');
                $values = [(int)$request['user_id'],$request['credential_id'],$request['public_key'],$request['sign_count'],$request['device_label'],$type,$request['aaguid'],$request['authenticator_attachment'],$request['transports'],$request['user_agent'],$request['requested_ip']];
                if ($scoped) { $values[] = $request['rp_id']; }
                $insert->execute($values);
                $credentialId = self::insertId($pdo, 'user_webauthn_credentials');
            }
            $pdo->prepare('UPDATE device_registration_requests SET status=?,decided_at=NOW(),decided_by=?,credential_record_id=? WHERE id=?')->execute([$decision,$actor,$credentialId,$id]);
            self::event($pdo,$id,$actor,$decision);
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }

    private static function insertId(PDO $pdo, string $table): int
    {
        return (int)(method_exists($pdo, 'lastInsertIdForTable') ? $pdo->lastInsertIdForTable($table) : $pdo->lastInsertId());
    }

    private static function event(PDO $pdo, int $id, int $actor, string $type): void
    {
        $pdo->prepare('INSERT INTO device_registration_request_events (request_id,actor_id,event_type,created_at) VALUES (?,?,?,NOW())')->execute([$id,$actor,$type]);
    }
}
