<?php
declare(strict_types=1);
namespace App\Http;
use App\Tenancy\OfferReadMode;

/** During migration, legacy offer endpoints may not bypass the scoped controllers. */
final class TenantOfferRouteBoundary
{
    public static function enforce(string $method,string $path,bool $tenantReady=false): bool
    {
        if(!OfferReadMode::enabled()||$tenantReady||($path!=='/system/offers'&&!str_starts_with($path,'/system/offers/')))return true;
        http_response_code(403);header('Cache-Control: no-store');
        echo 'Dieser Angebotsablauf ist für den Mandantenbetrieb noch nicht freigegeben.';
        return false;
    }
}
