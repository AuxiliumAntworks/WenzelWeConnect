<?php
namespace App\Auth;

use App\Core\Database;
use App\Services\BrowserTestAccessService;
use App\Services\TrustedNetworkService;

final class Auth
{
    private const INTENDED_URL_SESSION_KEY = 'auth_intended_url';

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
        $user = self::user();
        return $user !== null
            && !empty($_SESSION['2fa_passed'])
            // Abmeldung über ein verknüpftes Mandantenkonto; Impersonation ist an den Superadmin gebunden.
            && (!empty($_SESSION['superadmin_impersonation_origin_user_id']) || !AccountLinkService::sessionRevoked($user, $_SESSION))
            && \App\Tenancy\TenantLoginAccess::allows(Database::pdo(), (int)$_SESSION['user_id'], $_SERVER)
            && self::deviceCredentialStillValid()
            && BrowserTestAccessService::sessionStillValid($_SESSION, $_SERVER);
    }

    /**
     * Prueft bei JEDEM Seitenaufruf erneut, ob das Geraet, ueber das diese
     * Session urspruenglich per Geraete-Authentifizierung freigegeben wurde,
     * noch aktiv ist, sofern die Geräte-Authentifizierung weiterhin aktiviert ist. Ohne diese Pruefung wuerde das Widerrufen eines Geraets
     * in den Benutzereinstellungen eine bereits laufende Session nicht
     * beenden - der Zugriff wuerde trotz Widerruf weiterlaufen, bis die
     * Session natuerlich ablaeuft oder sich der Benutzer ausloggt.
     */
    private static function deviceCredentialStillValid(): bool
    {
        $hasImpersonation = !empty($_SESSION['superadmin_impersonation_origin_user_id']);
        if ($hasImpersonation && ((int)($_SESSION['superadmin_impersonated_user_id'] ?? 0) !== (int)($_SESSION['user_id'] ?? 0)
            || !self::isSuperadmin((int)$_SESSION['superadmin_impersonation_origin_user_id']))) { return false; }
        $originId = self::impersonationOriginUserId();
        if ($hasImpersonation && $originId === null) { return false; }
        $credentialUserId = $originId ?? (int)($_SESSION['user_id'] ?? 0);
        $deviceUser = \App\Services\UserDeviceAuthenticationPolicy::activeUser(Database::pdo(), $credentialUserId);
        if ($deviceUser === null) { return false; }
        $sysadminDeviceRequired = \App\Services\SysadminDeviceAuthenticationPolicy::enforced(Database::pdo(), $credentialUserId);
        if (!$sysadminDeviceRequired && !\App\Services\UserDeviceAuthenticationPolicy::required($deviceUser)) { return true; }
        $credentialId = $_SESSION['device_credential_id'] ?? null;
        if ($credentialId === null) {
            if ($sysadminDeviceRequired) { return false; }
            // The existing explicit, short-lived browser test access remains separate.
            if (!empty($_SESSION['browser_test_access_id'])) {
                return BrowserTestAccessService::sessionStillValid($_SESSION, $_SERVER);
            }
            // Re-evaluate the current network: a former office login is no bypass outside it.
            $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
            return $clientIp !== '' && TrustedNetworkService::isTrusted($clientIp);
        }
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_webauthn_credentials WHERE id = :id AND user_id = :uid AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([':id' => (int)$credentialId, ':uid' => $credentialUserId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function requireLogin(): void
    {
        if (self::check()) {
            return;
        }

        $intendedUrl = self::captureIntendedUrl();
        $deviceRevoked = !empty($_SESSION['user_id']) && !empty($_SESSION['2fa_passed']) && !self::deviceCredentialStillValid();
        if (session_status() === PHP_SESSION_ACTIVE) {
            // Authentifizierungsdaten verwerfen, das sichere ursprüngliche GET-Ziel
            // aber über Login, 2FA und Geräteprüfung hinweg erhalten.
            $_SESSION = [];
            @session_regenerate_id(true);
            if ($intendedUrl !== null) {
                $_SESSION[self::INTENDED_URL_SESSION_KEY] = $intendedUrl;
            }
        }
        $target = $deviceRevoked
            ? '/system/login/?device_error=' . rawurlencode('Eine gültige Geräte-Bestätigung ist erforderlich. Bitte erneut anmelden.')
            : '/system/login';
        header('Location: ' . $target);
        exit;
    }

    /**
     * Merkt ausschließlich interne, lesende Admin-Ziele. Login- und
     * Authentifizierungsrouten dürfen nie selbst zum Rücksprungziel werden.
     */
    public static function captureIntendedUrl(?string $requestUri = null): ?string
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return self::peekIntendedUrl(null);
        }

        $safeUrl = self::safeIntendedUrl($requestUri ?? (string)($_SERVER['REQUEST_URI'] ?? ''));
        if ($safeUrl !== null && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::INTENDED_URL_SESSION_KEY] = $safeUrl;
        }
        return $safeUrl ?? self::peekIntendedUrl(null);
    }

    public static function peekIntendedUrl(?string $default = '/system/'): ?string
    {
        $safeUrl = self::safeIntendedUrl((string)($_SESSION[self::INTENDED_URL_SESSION_KEY] ?? ''));
        return $safeUrl ?? $default;
    }

    public static function consumeIntendedUrl(string $default = '/system/'): string
    {
        $safeUrl = self::safeIntendedUrl((string)($_SESSION[self::INTENDED_URL_SESSION_KEY] ?? ''));
        unset($_SESSION[self::INTENDED_URL_SESSION_KEY]);
        return $safeUrl ?? $default;
    }

    private static function safeIntendedUrl(string $candidate): ?string
    {
        $candidate = \App\Http\SystemUrl::canonical(trim($candidate));
        if ($candidate === ''
            || strlen($candidate) > 4000
            || str_contains($candidate, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $candidate)) {
            return null;
        }
        $parts = parse_url($candidate);
        if (!is_array($parts)
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])) {
            return null;
        }

        $path = (string)($parts['path'] ?? '');
        if ($path !== '/system' && !str_starts_with($path, '/system/')) {
            return null;
        }
        foreach (['/system/login', '/system/2fa', '/system/device-verify', '/system/logout'] as $authPath) {
            if ($path === $authPath || $path === $authPath.'/' || str_starts_with($path, $authPath.'/')) {
                return null;
            }
        }

        $query = (string)($parts['query'] ?? '');
        return $path.($query !== '' ? '?'.$query : '');
    }

    public static function isSysadmin(?int $userId = null): bool
    {
        $userId = $userId ?: (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            return false;
        }

        return SysadminAccess::allows(Database::pdo(),$userId);
    }

    /**
     * Sysadmins stehen in der Rollen-Hierarchie über Superadmins und erben
     * deshalb alle bestehenden Superadmin-Prüfungen.
     */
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
              AND (LOWER(r.code) IN ("superadmin", "sysadmin")
                   OR LOWER(r.name) IN ("superadmin", "sysadmin"))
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

        // Superadmin und der übergeordnete Sysadmin erhalten bewusst Vollzugriff.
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
