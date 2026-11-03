<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;

final class OfferReadMode
{
    /** Local pilot unchanged; in production only for a tenant whose offer area is released. TENANT_OFFER_READS stays the emergency switch. */
    public static function enabled(): bool
    {
        if (Env::get('TENANT_OFFER_READS') !== '1') return false;
        return Env::get('APP_ENV') === 'local' || TenantRequestContext::released('offers') === true;
    }
}
