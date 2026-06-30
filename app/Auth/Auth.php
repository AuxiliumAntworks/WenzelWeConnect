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
        return self::user() !== null && !empty($_SESSION['2fa_passed']);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: /admin/login');
            exit;
        }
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
