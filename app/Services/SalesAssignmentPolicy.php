<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\Auth;
use App\Core\Database;

final class SalesAssignmentPolicy
{
    public static function canManage(): bool
    {
        $userId=(int)($_SESSION['user_id']??0);
        return $userId>0 && (Auth::isSysadmin($userId)
            || SalesAssignmentSettingsService::allows(Database::pdo(),$userId));
    }
}
