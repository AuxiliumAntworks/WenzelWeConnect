<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class UserAccountPolicy
{
    public static function isSysadmin(PDO $pdo, int $userId): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id AND (LOWER(r.code)="sysadmin" OR LOWER(r.name)="sysadmin") LIMIT 1');
        $stmt->execute([':id'=>$userId]);
        return (bool)$stmt->fetchColumn();
    }
}
