<?php
namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use Throwable;

final class BrowserTestAccessService
{
    public const TOKEN_TTL_MINUTES = 10;
    public const SESSION_TTL_SECONDS = 3600;

    public static function ensureSchema(?PDO $pdo = null): void
    {
        $pdo ??= Database::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS browser_test_access_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            bound_ip VARCHAR(45) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            used_ip VARCHAR(45) NULL,
            used_user_agent TEXT NULL,
            revoked_at DATETIME NULL,
            revoked_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_browser_test_access_token_hash (token_hash),
            KEY idx_browser_test_access_user (user_id, expires_at),
            KEY idx_browser_test_access_creator (created_by, created_at),
            KEY idx_browser_test_access_expiry (expires_at, used_at, revoked_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /** @return array{id:int,token:string,expires_at:string} */
    public static function create(int $userId, int $createdBy, string $boundIp): array
    {
        if ($userId <= 0 || $createdBy <= 0 || !filter_var($boundIp, FILTER_VALIDATE_IP)) {
            throw new \InvalidArgumentException('Der Browser-Testzugang benötigt Benutzer und gültige Client-IP.');
        }

        $pdo = Database::pdo();
        self::ensureSchema($pdo);
        $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = (new DateTimeImmutable('+' . self::TOKEN_TTL_MINUTES . ' minutes'))->format('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            if (SysadminDeviceAuthenticationPolicy::enforced($pdo, $userId, true)) {
                throw new \DomainException('Bei aktiver Sysadmin-Gerätepflicht ist kein Browser-Testzugang ohne Geräteprüfung möglich.');
            }
            // Pro Benutzer und Ersteller bleibt nur der zuletzt erzeugte, noch nicht
            // verwendete Link offen. So bleiben versehentlich kopierte Altlinks nicht aktiv.
            $pdo->prepare('UPDATE browser_test_access_tokens
                SET revoked_at=NOW(), revoked_by=:revoked_by, updated_at=NOW()
                WHERE user_id=:user_id AND created_by=:creator_id AND used_at IS NULL AND revoked_at IS NULL')
                ->execute([
                    ':user_id' => $userId,
                    ':revoked_by' => $createdBy,
                    ':creator_id' => $createdBy,
                ]);
            $pdo->prepare('INSERT INTO browser_test_access_tokens
                (token_hash, user_id, created_by, bound_ip, expires_at, created_at, updated_at)
                VALUES (:token_hash,:user_id,:created_by,:bound_ip,:expires_at,NOW(),NOW())')
                ->execute([
                    ':token_hash' => hash('sha256', $rawToken),
                    ':user_id' => $userId,
                    ':created_by' => $createdBy,
                    ':bound_ip' => $boundIp,
                    ':expires_at' => $expiresAt,
                ]);
            $tokenId = (int)$pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return ['id' => $tokenId, 'token' => $rawToken, 'expires_at' => $expiresAt];
    }

    /** @return array{token_id:int,expires_at:string,user:array}|null */
    public static function consume(string $rawToken, string $clientIp, string $userAgent, ?array $server = null): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $rawToken) || !filter_var($clientIp, FILTER_VALIDATE_IP)) {
            return null;
        }

        $pdo = Database::pdo();
        self::ensureSchema($pdo);
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT
                    t.id AS browser_test_token_id,
                    t.bound_ip AS browser_test_bound_ip,
                    t.expires_at AS browser_test_expires_at,
                    u.*
                FROM browser_test_access_tokens t
                JOIN users u ON u.id=t.user_id
                WHERE t.token_hash=:token_hash
                  AND t.used_at IS NULL
                  AND t.revoked_at IS NULL
                  AND t.expires_at>NOW()
                  AND u.status="active"
                LIMIT 1 FOR UPDATE');
            $stmt->execute([':token_hash' => hash('sha256', $rawToken)]);
            $row = $stmt->fetch();
            if (!$row || !hash_equals((string)$row['browser_test_bound_ip'], $clientIp)) {
                $pdo->rollBack();
                return null;
            }

            if (SysadminDeviceAuthenticationPolicy::enforced($pdo, (int)$row['id'], true)) {
                $pdo->rollBack();
                return null;
            }

            $_SESSION ??= [];
            \App\Tenancy\TenantLoginAccess::guardGrant($pdo, (int)$row['id'], $server ?? $_SERVER, $_SESSION);

            $update = $pdo->prepare('UPDATE browser_test_access_tokens
                SET used_at=NOW(), used_ip=:used_ip, used_user_agent=:used_user_agent, updated_at=NOW()
                WHERE id=:id AND used_at IS NULL AND revoked_at IS NULL AND expires_at>NOW()');
            $update->execute([
                ':used_ip' => $clientIp,
                ':used_user_agent' => mb_substr($userAgent, 0, 1000),
                ':id' => (int)$row['browser_test_token_id'],
            ]);
            if ($update->rowCount() !== 1) {
                $pdo->rollBack();
                return null;
            }
            $pdo->commit();

            $tokenId = (int)$row['browser_test_token_id'];
            $expiresAt = (string)$row['browser_test_expires_at'];
            unset($row['browser_test_token_id'], $row['browser_test_bound_ip'], $row['browser_test_expires_at']);
            return ['token_id' => $tokenId, 'expires_at' => $expiresAt, 'user' => $row];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function revoke(int $tokenId, int $revokedBy): bool
    {
        if ($tokenId <= 0 || $revokedBy <= 0) {
            return false;
        }
        $pdo = Database::pdo();
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('UPDATE browser_test_access_tokens
            SET revoked_at=COALESCE(revoked_at,NOW()), revoked_by=COALESCE(revoked_by,:revoked_by), updated_at=NOW()
            WHERE id=:id AND created_by=:created_by');
        $stmt->execute([':revoked_by' => $revokedBy, ':id' => $tokenId, ':created_by' => $revokedBy]);
        return $stmt->rowCount() === 1;
    }

    public static function sessionStillValid(array $session, array $server): bool
    {
        $tokenId = (int)($session['browser_test_access_id'] ?? 0);
        if ($tokenId <= 0) {
            return true;
        }
        $expiresAt = (int)($session['browser_test_access_session_expires_at'] ?? 0);
        $boundIp = (string)($session['browser_test_access_bound_ip'] ?? '');
        $clientIp = TrustedNetworkService::resolveClientIp($server);
        if ($expiresAt < time() || $boundIp === '' || $clientIp === '' || !hash_equals($boundIp, $clientIp)) {
            return false;
        }
        try {
            $stmt = Database::pdo()->prepare('SELECT 1 FROM browser_test_access_tokens
                WHERE id=:id AND user_id=:user_id AND used_at IS NOT NULL AND used_ip=:used_ip AND revoked_at IS NULL LIMIT 1');
            $stmt->execute([
                ':id' => $tokenId,
                ':user_id' => (int)($session['user_id'] ?? 0),
                ':used_ip' => $clientIp,
            ]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }
}
