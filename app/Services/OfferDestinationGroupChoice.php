<?php
declare(strict_types=1);
namespace App\Services;

/** Uses the already loaded offer snapshot; no extra read or persistent cache. */
final class OfferDestinationGroupChoice
{
    public static function required(array $rows): bool
    {
        foreach ($rows as $row) {
            if ((int)($row['is_enabled'] ?? 0) === 1
                && OfferServiceGroupPolicy::code($row) === 'route.destinations') return true;
        }
        return false;
    }
}
