<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use App\Core\Env;

/** Explicit rollout switch, shared by administration routes and navigation. */
final class TenantAdministrationAvailability
{
    public static function enabled(): bool
    {
        return Env::get('TENANT_PERMISSION_UI') === '1';
    }

    public static function visible(): bool
    {
        return self::enabled() && !Auth::isViewAsActive() && !Auth::isImpersonating();
    }
}
