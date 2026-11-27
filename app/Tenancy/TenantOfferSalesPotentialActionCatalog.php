<?php
declare(strict_types=1);
namespace App\Tenancy;

use InvalidArgumentException;

/**
 * Decision A2 (26.11.2026, package B-II-b customer views): sales potential of offers in the tenant path, granted
 * separately from the confirmed 39-action offer role standard (same storage and resolver as the other offer actions,
 * own administration and audit). Start values: roles "Kundenbetreuer" (sales_external) and "Administrator" (admin).
 */
final class TenantOfferSalesPotentialActionCatalog
{
    public const LABELS = [
        'sales_potential.view'=>'Umsatzpotenzial ansehen',
        'sales_potential.edit'=>'Umsatzpotenzial bearbeiten',
    ];
    private const READ_ACTIONS = ['sales_potential.view'];
    /** Role standards A2, applied by the base setup and (for existing roles) migration 557. */
    public const ROLE_STANDARDS = [
        'admin'=>['sales_potential.view','sales_potential.edit'],
        'sales_external'=>['sales_potential.view','sales_potential.edit'],
    ];

    public static function requiredLevel(string $action): AccessLevel
    {
        $prefix = 'action.offers.';
        $key = str_starts_with($action, $prefix) ? substr($action, strlen($prefix)) : '';
        if (!array_key_exists($key, self::LABELS)) throw new InvalidArgumentException('Unbekanntes Umsatzpotenzialrecht.');
        return in_array($key, self::READ_ACTIONS, true) ? AccessLevel::Read : AccessLevel::Write;
    }
}
