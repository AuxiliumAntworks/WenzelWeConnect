<?php
declare(strict_types=1);
namespace App\Auth;

use PDO;

/** Live global authority. Never cached in the session or materialized as tenant grants. */
final class SysadminAccess
{
    private const ROLE_SQL = "(LOWER(sysadmin_role.code)='sysadmin' OR LOWER(sysadmin_role.name)='sysadmin')";

    /** Trusted user alias u; usable inside the same SQL snapshot as a protected read. */
    public const USER_SQL = "(u.status='active' AND EXISTS (
        SELECT 1 FROM user_roles sysadmin_assignment
        JOIN roles sysadmin_role ON sysadmin_role.id=sysadmin_assignment.role_id
        WHERE sysadmin_assignment.user_id=u.id AND ".self::ROLE_SQL."))";

    public static function allows(PDO $pdo, int $actor, bool $lock=false): bool
    {
        if($actor<=0)return false;
        $s=$pdo->prepare("SELECT u.id FROM users u
            JOIN user_roles sysadmin_assignment ON sysadmin_assignment.user_id=u.id
            JOIN roles sysadmin_role ON sysadmin_role.id=sysadmin_assignment.role_id
            WHERE u.id=? AND u.status='active' AND ".self::ROLE_SQL.($lock?' FOR UPDATE':''));
        $s->execute([$actor]);
        return (bool)$s->fetchColumn();
    }
}
