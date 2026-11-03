<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;

/**
 * Tenant customer path (user decision 2026-11-02): own emergency switch TENANT_CUSTOMER_READS and the
 * current tenant's 'customers' release. The offer path always includes customers (local pilot unchanged).
 */
final class CustomerReadMode
{
    public static function enabled(): bool
    {
        if (OfferReadMode::enabled()) return true;
        return Env::get('TENANT_CUSTOMER_READS') === '1' && TenantRequestContext::released('customers') === true;
    }
}
