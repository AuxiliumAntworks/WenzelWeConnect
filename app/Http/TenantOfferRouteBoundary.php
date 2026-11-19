<?php
declare(strict_types=1);
namespace App\Http;
use App\Tenancy\OfferReadMode;

/** During migration, legacy offer endpoints may not bypass the scoped controllers. */
final class TenantOfferRouteBoundary
{
    /** Offer delivery paths (mail, link mail, internal mail, cooperation mail): second step of Paket C (decision C3). */
    public const DELIVERY = ['/system/offers/send-mail','/system/offers/send-mail/reconcile','/system/offers/send-link-mail',
        '/system/offers/send-link-mail/deliver','/system/offers/send-link-mail/reconcile','/system/offers/send-internal-mail',
        '/system/offers/send-internal-mail/reconcile','/system/offers/cooperation-mail'];

    /** In offer mode delivery stays closed until its own switch TENANT_OFFER_DELIVERY is set; previous path unaffected. */
    public static function deliveryClosed(string $path): bool
    {
        return OfferReadMode::enabled() && in_array(rtrim($path,'/'),self::DELIVERY,true) && \App\Core\Env::get('TENANT_OFFER_DELIVERY')!=='1';
    }

    /**
     * Same rule as enforce() for links in views (Paket C-II-d, decision D12, 12.11.2026): in offer mode a registered offer
     * route without tenantReady is closed for every tenant, the legacy owner included. Unknown paths stay open here.
     */
    public static function opens(string $path): bool
    {
        $path=(string)(parse_url($path,PHP_URL_PATH)?:'/');
        if(self::deliveryClosed($path))return false;
        if(!OfferReadMode::enabled()||($path!=='/system/offers'&&!str_starts_with($path,'/system/offers/')))return true;
        return Router::tenantReadyPath($path)!==false;
    }

    public static function enforce(string $method,string $path,bool $tenantReady=false): bool
    {
        if(self::deliveryClosed($path)){
            http_response_code(403);header('Cache-Control: no-store');
            echo 'Der Angebotsversand ist für den Mandantenbetrieb noch nicht freigegeben.';
            return false;
        }
        if(!OfferReadMode::enabled()||$tenantReady||($path!=='/system/offers'&&!str_starts_with($path,'/system/offers/')))return true;
        http_response_code(403);header('Cache-Control: no-store');
        echo 'Dieser Angebotsablauf ist für den Mandantenbetrieb noch nicht freigegeben.';
        return false;
    }
}
