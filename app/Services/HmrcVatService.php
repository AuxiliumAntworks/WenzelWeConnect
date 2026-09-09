<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use DateTimeImmutable;

final class HmrcVatService
{
    public static function check(PDO $pdo, string $uid, string $fallbackCountry = '', ?callable $http = null): array {
        $http ??= [VatHttpClient::class, 'request'];
        $normalized = \App\Services\VatNumberService::normalize($uid, $fallbackCountry);
        $normalized['country_code'] = 'GB';
        $vrn = preg_replace('/\D+/', '', (string)($normalized['vat_number'] ?? '')) ?: '';
        if (!in_array(strlen($vrn), [9, 12], true)) {
            return [
                'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'error_type'=>'format',
                'message'=>'Eine britische VAT ID muss aus GB und einer 9- oder 12-stelligen Nummer bestehen.',
                'normalized'=>['country_code'=>'GB','vat_number'=>$vrn,'display'=>'GB'.$vrn],
                'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            ];
        }
        $normalized = ['country_code'=>'GB','vat_number'=>$vrn,'display'=>'GB'.$vrn];
        $config = \App\Services\HmrcVatConfigService::load($pdo);
        if (empty($config['enabled'])) {
            return [
                'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'error_type'=>'not_configured',
                'message'=>'Die Prüfung britischer VAT IDs über HMRC ist in den Einstellungen nicht aktiviert.',
                'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            ];
        }
        if (empty($config['configured'])) {
            return [
                'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'error_type'=>'not_configured',
                'message'=>'HMRC Client ID oder Client Secret fehlt. Die britische VAT ID wurde nicht geprüft.',
                'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            ];
        }

        $token = \App\Services\HmrcVatTokenService::accessToken($pdo, $config, $http);
        if (empty($token['ok'])) {
            return [
                'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'error_type'=>'authentication',
                'message'=>(string)($token['message'] ?? 'HMRC-Anmeldung fehlgeschlagen.'),
                'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
                'http_code'=>(int)($token['http_code'] ?? 0),
            ];
        }

        $url = rtrim((string)$config['base_url'], '/').'/organisations/vat/check-vat-number/lookup/'.rawurlencode($vrn);
        $response = $http('GET', $url, [
            'Accept: application/vnd.hmrc.2.0+json',
            'Authorization: Bearer '.(string)$token['access_token'],
            'User-Agent: Wenzel-WeConnect/1.0 HMRC-VAT-Check',
        ], '', 20);
        $httpCode = (int)$response['http_code'];
        $data = json_decode((string)$response['body'], true);
        $data = is_array($data) ? $data : [];

        if ($httpCode === 404) {
            return [
                'ok'=>true, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'message'=>'Die VAT ID ist laut HMRC nicht als britisches umsatzsteuerpflichtiges Unternehmen registriert.',
                'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
                'request_date'=>date('Y-m-d'), 'request_date_display'=>date('d.m.Y'), 'http_code'=>$httpCode,
            ];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            $errorCode = trim((string)($data['code'] ?? ''));
            $errorMessage = trim((string)($data['message'] ?? $response['error'] ?? ''));
            $type = $httpCode === 400 ? 'format' : (($httpCode === 401 || $httpCode === 403) ? 'authentication' : ($httpCode === 429 ? 'throttled' : 'unavailable'));
            if ($httpCode === 401) { \App\Services\HmrcVatTokenService::clearCachedToken($pdo); }
            return [
                'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
                'error_type'=>$type,
                'message'=>'HMRC-Prüfung fehlgeschlagen'.($httpCode > 0 ? ' (HTTP '.$httpCode.')' : '').($errorCode !== '' ? ' · '.$errorCode : '').($errorMessage !== '' ? ': '.$errorMessage : '.'),
                'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
                'http_code'=>$httpCode,
            ];
        }

        $target = is_array($data['target'] ?? null) ? $data['target'] : [];
        $addressData = is_array($target['address'] ?? null) ? $target['address'] : [];
        $name = trim((string)($target['name'] ?? ''));
        $line1 = trim((string)($addressData['line1'] ?? ''));
        $postcode = strtoupper(trim((string)($addressData['postcode'] ?? '')));
        $countryCode = strtoupper(trim((string)($addressData['countryCode'] ?? 'GB'))) ?: 'GB';
        $address = trim(implode("\n", array_filter([$line1, $postcode, $countryCode], static fn($v): bool => trim((string)$v) !== '')));
        $processingDate = trim((string)($data['processingDate'] ?? ''));
        $requestDate = '';
        if ($processingDate !== '') {
            try { $requestDate = (new DateTimeImmutable($processingDate))->format('Y-m-d'); }
            catch (Throwable) { $requestDate = substr($processingDate, 0, 10); }
        }
        if ($requestDate === '') { $requestDate = date('Y-m-d'); }

        return [
            'ok'=>true,
            'valid'=>true,
            'registry_provider'=>'hmrc',
            'registry_label'=>'HMRC',
            'message'=>'Die VAT ID ist laut HMRC registriert. Firmenname und verfügbare Registeradresse wurden bereitgestellt.',
            'normalized'=>$normalized,
            'country_code'=>'GB',
            'vat_number'=>$vrn,
            'uid'=>'GB'.$vrn,
            'name'=>$name,
            'address'=>$address,
            'name_available'=>$name !== '',
            'address_available'=>$address !== '',
            'company_data_available'=>$name !== '' || $address !== '',
            'request_date'=>$requestDate,
            'request_date_display'=>date('d.m.Y', strtotime($requestDate)),
            'processing_date'=>$processingDate,
            'http_code'=>$httpCode,
            'hmrc_target'=>$target,
            'registry_address_line1'=>$line1,
            'registry_postcode'=>$postcode,
            'registry_country_code'=>$countryCode,
            // Die öffentliche HMRC-Lookup-Antwort liefert nur line1, postcode und countryCode.
            // Der Ort ist damit nicht separat verfügbar; der Datensatz ist für eine automatische
            // Adresskorrektur bewusst als unvollständig markiert.
            'address_is_partial'=>true,
        ];
    }
}
