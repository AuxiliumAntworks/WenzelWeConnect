<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\Env;

/** Explicit rollout switch for the tenant-separated tender workflows. */
final class TenantTenderMode
{
    public static function enabled(): bool
    {
        return Env::get('TENANT_TENDER_WORKFLOWS') === '1';
    }
}
