<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;

final class OfferReadMode
{
    public static function enabled(): bool
    {
        return Env::get('APP_ENV') === 'local' && Env::get('TENANT_OFFER_READS') === '1';
    }
}
