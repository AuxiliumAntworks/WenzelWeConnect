<?php
declare(strict_types=1);
namespace App\Http;

use App\Tenancy\OfferReadMode;

/** No legacy tender, public-token or reminder path may bypass the local tenant pilot. */
final class TenantTenderRouteBoundary
{
    public static function enforce(string $path,bool $tenantReady): bool
    {
        $protected=$path==='/system/tenders'||str_starts_with($path,'/system/tenders/')
            ||str_starts_with($path,'/tender/')||str_starts_with($path,'/ausschreibung/')
            ||in_array($path,['/cron/tender-reminders','/cron/tender-portal-reminders'],true);
        if(!OfferReadMode::enabled()||!$protected||$tenantReady)return true;
        http_response_code(403);header('Cache-Control: no-store');
        echo 'Dieser Ausschreibungsablauf ist für den Mandantenbetrieb noch nicht freigegeben.';
        return false;
    }
}
