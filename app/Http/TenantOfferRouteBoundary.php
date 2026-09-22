<?php
declare(strict_types=1);
namespace App\Http;
use App\Tenancy\OfferReadMode;

/** During migration, legacy offer endpoints may not bypass the scoped controllers. */
final class TenantOfferRouteBoundary
{
    public const METHODS=[
        '/admin/offers/pdf-archives'=>['GET','HEAD'],
        '/admin/offers/pdf-archive-download'=>['GET','HEAD'],
        '/admin/offers/duplicate'=>['GET','HEAD','POST'],
        '/admin/offers/create-version'=>['GET','HEAD','POST'],
        '/admin/offers/statistik'=>['GET','HEAD'],
        '/admin/offers/statistik/angebote'=>['GET','HEAD'],
        '/admin/offers/statistik/angebote.xlsx'=>['GET','HEAD'],
        '/admin/offers/statistik/kunden.xlsx'=>['GET','HEAD'],
        '/admin/offers'=>['GET','HEAD'],
        '/admin/offers/show'=>['GET','HEAD'],
        '/admin/offers/create'=>['GET','HEAD','POST'],
        '/admin/offers/edit'=>['GET','HEAD','POST'],
        '/admin/offers/customer-search'=>['GET','HEAD'],
        '/admin/offers/contact-search'=>['GET','HEAD'],
        '/admin/offers/address-search'=>['GET','HEAD'],
        '/admin/offers/customer-internal-note'=>['GET','HEAD'],
        '/admin/offers/status-update'=>['POST'],
        '/admin/offers/comment-create'=>['POST'],
        '/admin/offers/trash'=>['GET','HEAD'],
        '/admin/offers/hide'=>['POST'],
        '/admin/offers/restore'=>['POST'],
    ];
    public static function permits(string $method,string $path): bool
    {
        if($path!=='/admin/offers'&&!str_starts_with($path,'/admin/offers/'))return true;
        return in_array($method,self::METHODS[$path]??[],true);
    }
    public static function enforce(string $method,string $path): bool
    {
        if(!OfferReadMode::enabled()||self::permits($method,$path))return true;
        http_response_code(403);header('Cache-Control: no-store');
        echo 'Dieser Angebotsablauf ist für den Mandantenbetrieb noch nicht freigegeben.';
        return false;
    }
}
