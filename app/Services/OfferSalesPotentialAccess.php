<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;

final class OfferSalesPotentialAccess
{
    public const PERMISSION = 'offers.sales_potential';

    public static function allowed(): bool
    {
        // The tenant action catalog does not yet authorize sales-potential fields.
        return !\App\Tenancy\OfferReadMode::enabled() && Auth::can(self::PERMISSION);
    }
}
