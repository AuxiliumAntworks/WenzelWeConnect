<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class VatRegistryService
{
    public static function check(PDO $pdo, string $uid, string $fallbackCountry = ''): array {
        $normalized = \App\Services\VatNumberService::normalize($uid, $fallbackCountry);
        $countryCode = strtoupper((string)($normalized['country_code'] ?? ''));
        if ($countryCode === 'UK') { $countryCode = 'GB'; }
        if ($countryCode === 'GB') {
            return \App\Services\HmrcVatService::check($pdo, $uid, $fallbackCountry);
        }
        $result = \App\Services\ViesVatService::check($uid, $fallbackCountry);
        $result['registry_provider'] = 'vies';
        $result['registry_label'] = 'VIES';
        return $result;
    }
}
