<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Also applies to direct/CLI callers that do not dispatch an HTTP route. */
final class LegacyTenderAccess
{
    public static function requireLegacy(): void
    {
        if(OfferReadMode::enabled())throw new \DomainException('Dieser bisherige Ausschreibungsablauf ist im Mandantenbetrieb noch nicht freigegeben.');
    }
}
