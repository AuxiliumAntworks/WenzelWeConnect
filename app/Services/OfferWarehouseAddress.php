<?php
declare(strict_types=1);
namespace App\Services;

/** Formats only the selected location's captured address, without live database lookups. */
final class OfferWarehouseAddress
{
    public static function format(array $location): string
    {
        $address = WarehouseDeliveryHours::addressFields($location);
        $city = trim($address['postal_code'].' '.$address['city']);
        return implode("\n", array_values(array_filter([
            $address['street'], $city, CountryDisplayService::name($address['country_code']),
        ], static fn(string $line): bool => $line !== '')));
    }
}
