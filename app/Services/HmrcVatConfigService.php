<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class HmrcVatConfigService
{
    public static function load(PDO $pdo): array {
        $environment = strtolower(trim((string)OfferSettingStore::get($pdo, 'hmrc_vat_environment', 'sandbox')));
        if (!in_array($environment, ['sandbox', 'production'], true)) { $environment = 'sandbox'; }
        $clientId = trim((string)OfferSettingStore::get($pdo, 'hmrc_vat_client_id', ''));
        $secretPayload = trim((string)OfferSettingStore::get($pdo, 'hmrc_vat_client_secret_encrypted', ''));
        $clientSecret = $secretPayload !== '' ? \App\Services\HmrcVatCipher::decrypt($pdo, $secretPayload) : '';
        return [
            'enabled' => OfferSettingStore::get($pdo, 'hmrc_vat_check_enabled', '0') === '1',
            'environment' => $environment,
            'base_url' => $environment === 'production' ? 'https://api.service.hmrc.gov.uk' : 'https://test-api.service.hmrc.gov.uk',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'configured' => $clientId !== '' && $clientSecret !== '',
            'client_hash' => hash('sha256', $environment.'|'.$clientId),
        ];
    }
}
