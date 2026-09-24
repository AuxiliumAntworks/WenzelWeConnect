<?php
declare(strict_types=1);
namespace App\Services;

/** Human-readable country names for addresses; never changes stored ISO values. */
final class CountryDisplayService
{
    public static function name(?string $value, array $countries = []): string
    {
        $value = trim((string)$value);
        if ($value === '') return '';
        $code = strtoupper($value);
        $code = ['UK'=>'GB', 'EL'=>'GR'][$code] ?? $code;
        $label = trim((string)($countries[$code] ?? $countries[strtoupper($value)] ?? $value));
        $label = trim((string)preg_replace('/\s*\([A-Z]{2}\)\s*$/i', '', $label));
        if ($label !== '' && !preg_match('/^[A-Z]{2}$/iD', $label)) return $label;
        if (isset(ShippingnetAddressFormatService::COUNTRY_NAMES[$code])) {
            return ShippingnetAddressFormatService::COUNTRY_NAMES[$code];
        }
        if ($code !== 'ZZ' && preg_match('/^[A-Z]{2}$/D', $code) && class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'de');
            if ($name !== '' && $name !== $code) return $name;
        }
        return $value;
    }
}
