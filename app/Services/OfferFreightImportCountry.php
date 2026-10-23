<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

/** Explicit destination of one offer import; older open forms retain their contract. */
final class OfferFreightImportCountry
{
    public static function fromPost(array $post): ?string
    {
        if (!array_key_exists('freight_destination_country', $post)) return null;
        $country = $post['freight_destination_country'];
        if (!is_string($country) || !preg_match('/^[A-Z]{2}$/D', $country)) {
            throw new RuntimeException('Bitte das Bestimmungsland auswählen.', 422);
        }
        return $country;
    }

    public static function forBlock(array $data, string $fallback): string
    {
        $country = strtoupper(trim((string)($data['freight_matrix_basis_country_code'] ?? '')));
        return preg_match('/^[A-Z]{2}$/D', $country) ? $country : $fallback;
    }

    public static function setsForBlock(array $sets, string $country, array $data): array
    {
        $filtered = OfferLogisticsContextService::filterFreightSetsByDestinationCountry($sets, $country);
        // An offer's existing source remains available when only its country override changes.
        $savedId = (int)($data['freight_tariff_set_id'] ?? 0);
        if ($savedId <= 0 || in_array($savedId, array_map('intval', array_column($filtered, 'id')), true)) return $filtered;
        foreach ($sets as $set) {
            if ((int)$set['id'] === $savedId) { $filtered[] = $set; break; }
        }
        return $filtered;
    }

    public static function apply(array $validation, ?string $country): array
    {
        if ($country === null) return $validation;
        self::fromPost(['freight_destination_country'=>$country]);
        $sourceCountry = strtoupper(trim((string)($validation['country_code'] ?? '')));
        if ($sourceCountry !== '' && $sourceCountry !== $country) {
            throw new RuntimeException('Das Land der Importtabelle ('.$sourceCountry.') stimmt nicht mit dem gewählten Bestimmungsland ('.$country.') überein. Bitte die Länderangaben prüfen.', 422);
        }
        $validation['country_code'] = $country;
        return $validation;
    }
}
