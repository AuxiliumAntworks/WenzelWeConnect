<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/**
 * Decisions W5/W6 (05.11.2026): price request actions of the tenant offer path, granted separately from the confirmed
 * 39-action offer role standard (same storage and resolver as the other offer actions, own administration).
 */
final class TenantOfferPriceRequestActionCatalog
{
    public const LABELS = [
        'price_requests.view'=>'Preisanfragen ansehen',
        'price_requests.create'=>'Preisanfrage stellen',
        'price_requests.respond'=>'Preisanfrage beantworten/ablehnen',
    ];
    private const READ_ACTIONS = ['price_requests.view'];
    /** Role standards W5, applied by the base setup and (for existing roles) migration 487. */
    public const ROLE_STANDARDS = [
        'admin'=>['price_requests.view','price_requests.create','price_requests.respond'],
        'sales_internal'=>['price_requests.view','price_requests.create'],
        'sales_external'=>['price_requests.view','price_requests.create'],
        'disponent'=>['price_requests.view','price_requests.respond'],
        'viewer'=>['price_requests.view'],
    ];

    public static function requiredLevel(string $action): AccessLevel
    {
        $prefix = 'action.offers.';
        $key = str_starts_with($action, $prefix) ? substr($action, strlen($prefix)) : '';
        if (!array_key_exists($key, self::LABELS)) throw new InvalidArgumentException('Unbekanntes Preisanfragerecht.');
        return in_array($key, self::READ_ACTIONS, true) ? AccessLevel::Read : AccessLevel::Write;
    }
}
