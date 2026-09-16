<?php
namespace App\Auth;
use PDO;
use Throwable;

final class UserAdministrationAccess
{
    public static function isAdmin(PDO $pdo, int $userId): bool
    {
        if ($userId <= 0) { return false; }
        try {
            if (Auth::viewAsRoleId()) {
                $role = Auth::viewAsRole();
                return in_array(strtolower((string)($role['code'] ?? '')), ['admin','superadmin','sysadmin'], true)
                    || in_array(strtolower((string)($role['name'] ?? '')), ['admin','superadmin','sysadmin'], true);
            }
            if (Auth::isSuperadmin($userId)) { return true; }
            $stmt = $pdo->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code) IN ("admin","superadmin","sysadmin") OR LOWER(r.name) IN ("admin","superadmin","sysadmin")) LIMIT 1');
            $stmt->execute([':uid'=>$userId]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
