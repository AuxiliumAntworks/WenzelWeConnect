<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\Auth;

final class SalesAssignmentPolicy
{
    public const PERMISSION = 'sales.assignments.edit';
    public static function canManage(): bool
    {
        return Auth::isSuperadmin() || Auth::can(self::PERMISSION);
    }
}
