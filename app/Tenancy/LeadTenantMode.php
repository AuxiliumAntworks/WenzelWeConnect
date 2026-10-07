<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Activated separately from schema/ownership preparation and the old offer pilot. */
final class LeadTenantMode
{
    public static function enabled(): bool
    {
        return \App\Core\Env::get('TENANT_LEAD_WORKFLOWS') === '1';
    }
}
