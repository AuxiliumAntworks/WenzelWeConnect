<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Core\Env;

/** Explicit rollout switch for the tenant-separated tender workflows. */
final class TenantTenderMode
{
    /** Global switch (emergency off) plus, in a tenant request context, the tenant's tender release. */
    public static function enabled(): bool
    {
        return Env::get('TENANT_TENDER_WORKFLOWS') === '1' && TenantRequestContext::released('tenders') !== false;
    }
}
