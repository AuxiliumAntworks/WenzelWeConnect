<?php
namespace App\Auth;

use App\Core\Database;

final class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id AND status = "active" LIMIT 1');
        $stmt->execute([':id' => $_SESSION['user_id']]);
        return $stmt->fetch() ?: null;
    }

    public static function check(): bool
    {
        return self::user() !== null && !empty($_SESSION['2fa_passed']) && self::deviceCredentialStillValid();
    }

    /**
     * Prueft bei JEDEM Seitenaufruf erneut, ob das Geraet, ueber das diese
     * Session urspruenglich per Geraete-Authentifizierung freigegeben wurde,
     * noch aktiv ist. Ohne diese Pruefung wuerde das Widerrufen eines Geraets
     * in den Benutzereinstellungen eine bereits laufende Session nicht
     * beenden - der Zugriff wuerde trotz Widerruf weiterlaufen, bis die
     * Session natuerlich ablaeuft oder sich der Benutzer ausloggt.
     */
    private static function deviceCredentialStillValid(): bool
    {
        $credentialId = $_SESSION['device_credential_id'] ?? null;
        if ($credentialId === null) {
            return true;
        }
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_webauthn_credentials WHERE id = :id AND user_id = :uid AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([':id' => (int)$credentialId, ':uid' => (int)($_SESSION['user_id'] ?? 0)]);
        return (bool)$stmt->fetchColumn();
    }

    public static function requireLogin(): void
    {
        if (self::check()) {
            return;
        }

        $deviceRevoked = !empty($_SESSION['user_id']) && !empty($_SESSION['2fa_passed']) && !self::deviceCredentialStillValid();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $target = $deviceRevoked
            ? '/admin/login/?device_error=' . rawurlencode('Dieses Gerät wurde von einem Administrator gesperrt. Bitte erneut anmelden.')
            : '/admin/login';
        header('Location: ' . $target);
        exit;
    }

    public static function isSuperadmin(?int $userId = null): bool
    {
        $userId = $userId ?: (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        $sql = 'SELECT 1
            FROM user_roles ur
            JOIN roles r ON r.id = ur.role_id
            WHERE ur.user_id = :uid
              AND (r.code = "superadmin" OR r.name = "Superadmin")
            LIMIT 1';

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute([':uid' => $userId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function viewAsRoleId(): ?int
    {
        $roleId = (int)($_SESSION['superadmin_view_role_id'] ?? 0);
        if ($roleId <= 0) {
            return null;
        }
        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0 || !self::isSuperadmin($userId)) {
            unset($_SESSION['superadmin_view_role_id']);
            return null;
        }
        return $roleId;
    }

    public static function impersonatingUserId(): ?int
    {
        $impersonatedUserId = (int)($_SESSION['superadmin_impersonated_user_id'] ?? 0);
        if ($impersonatedUserId <= 0) {
            return null;
        }

        $currentUserId = (int)($_SESSION['user_id'] ?? 0);
        $originUserId = (int)($_SESSION['superadmin_impersonation_origin_user_id'] ?? 0);
        if ($currentUserId !== $impersonatedUserId || $originUserId <= 0 || !self::isSuperadmin($originUserId)) {
            self::clearImpersonation();
            return null;
        }

        return $impersonatedUserId;
    }

    public static function impersonatingUser(): ?array
    {
        $userId = self::impersonatingUserId();
        if ($userId === null) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id AND status = "active" LIMIT 1');
        $stmt->execute([':id' => $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function impersonationOriginUserId(): ?int
    {
        $originUserId = (int)($_SESSION['superadmin_impersonation_origin_user_id'] ?? 0);
        if ($originUserId <= 0 || !self::isImpersonating()) {
            self::clearImpersonation();
            return null;
        }
        return $originUserId;
    }

    public static function impersonationOriginUser(): ?array
    {
        $userId = self::impersonationOriginUserId();
        if ($userId === null) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id AND status = "active" LIMIT 1');
        $stmt->execute([':id' => $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function isImpersonating(): bool
    {
        return self::impersonatingUserId() !== null;
    }

    private static function clearImpersonation(): void
    {
        unset($_SESSION['superadmin_impersonated_user_id']);
        unset($_SESSION['superadmin_impersonation_origin_user_id']);
    }

    public static function viewAsRole(): ?array
    {
        $roleId = self::viewAsRoleId();
        if (!$roleId) {
            return null;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM roles WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $roleId]);
        $role = $stmt->fetch() ?: null;
        if (!$role) {
            unset($_SESSION['superadmin_view_role_id']);
            return null;
        }
        return $role;
    }

    public static function isViewAsActive(): bool
    {
        return self::viewAsRoleId() !== null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }

        $viewRoleId = self::viewAsRoleId();
        if ($viewRoleId) {
            $sql = 'SELECT 1 FROM role_permissions rp
                JOIN permissions p ON p.id = rp.permission_id
                WHERE rp.role_id = :rid AND p.code = :perm LIMIT 1';
            $stmt = Database::pdo()->prepare($sql);
            $stmt->execute([':rid' => $viewRoleId, ':perm' => $permission]);
            return (bool)$stmt->fetchColumn();
        }

        // Superadmin erhält bewusst Vollzugriff.
        // Damit blockieren neue Module nicht, wenn eine neue Permission zwar existiert,
        // aber noch nicht explizit einer Rolle zugeordnet wurde.
        if (self::isSuperadmin((int)$user['id'])) {
            return true;
        }

        $sql = 'SELECT 1 FROM users u
            JOIN user_roles ur ON ur.user_id = u.id
            JOIN role_permissions rp ON rp.role_id = ur.role_id
            JOIN permissions p ON p.id = rp.permission_id
            WHERE u.id = :uid AND p.code = :perm LIMIT 1';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute([':uid' => $user['id'], ':perm' => $permission]);
        return (bool)$stmt->fetchColumn();
    }

    public static function requirePermission(string $permission): void
    {
        if (!self::can($permission)) {
            http_response_code(403);
            exit('Zugriff verweigert.');
        }
    }
}
