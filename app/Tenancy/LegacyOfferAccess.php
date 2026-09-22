<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Service-level boundary remains necessary for callers outside the HTTP router. */
final class LegacyOfferAccess
{
    public const MESSAGE='Dieser bisherige Angebotsablauf ist im Mandantenbetrieb noch nicht freigegeben.';
    public static function requireLegacy(): void
    {
        if(OfferReadMode::enabled())throw new \DomainException(self::MESSAGE);
    }
    public static function denyHttp(): bool
    {
        if(!OfferReadMode::enabled())return false;
        http_response_code(403);header('Cache-Control: no-store');echo self::MESSAGE;
        return true;
    }
    public static function requireContext(?int $tenant): void
    {
        if($tenant===null)self::requireLegacy();
    }
}
