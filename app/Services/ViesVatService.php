<?php
declare(strict_types=1);

namespace App\Services;

final class ViesVatService
{
    public static function extractTag(string $xml, string $tag): string {
        if (preg_match('/<(?:\w+:)?'.preg_quote($tag, '/').'\b[^>]*>(.*?)<\/(?:\w+:)?'.preg_quote($tag, '/').'>/is', $xml, $m)) {
            return html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        return '';
    }

    public static function check(string $uid, string $fallbackCountry = '', ?callable $http = null): array {
        $normalized = \App\Services\VatNumberService::normalize($uid, $fallbackCountry);
        $countryCode = $normalized['country_code'];
        $vatNumber = $normalized['vat_number'];

        if (!preg_match('/^[A-Z]{2}$/', $countryCode) || $vatNumber === '') {
            return ['ok'=>false, 'valid'=>false, 'message'=>'Bitte eine gültige UID mit Länderkennzeichen eingeben, z. B. ATU12345678.', 'normalized'=>$normalized];
        }

        $endpoint = 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService';
        $soap = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:urn="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
            .'<soapenv:Header/><soapenv:Body><urn:checkVat>'
            .'<urn:countryCode>'.htmlspecialchars($countryCode, ENT_XML1, 'UTF-8').'</urn:countryCode>'
            .'<urn:vatNumber>'.htmlspecialchars($vatNumber, ENT_XML1, 'UTF-8').'</urn:vatNumber>'
            .'</urn:checkVat></soapenv:Body></soapenv:Envelope>';

        $headers = [
            'Content-Type: text/xml; charset=utf-8',
            'SOAPAction: ""',
            'Content-Length: '.strlen($soap),
            'User-Agent: Wenzel-Kalkulation/1.0 UID-Check',
        ];

        $http ??= [VatHttpClient::class, 'request'];
        $reply = $http('POST', $endpoint, $headers, $soap, 18);
        $response = !empty($reply['ok']) ? (string)$reply['body'] : false;
        $httpCode = (int)($reply['http_code'] ?? 0);
        $error = (string)($reply['error'] ?? '');

        if ($response === false || trim((string)$response) === '') {
            return ['ok'=>false, 'valid'=>false, 'message'=>'VIES konnte nicht erreicht werden. '.$error, 'normalized'=>$normalized, 'http_code'=>$httpCode];
        }

        if ($httpCode >= 400) {
            return ['ok'=>false, 'valid'=>false, 'message'=>'VIES antwortet derzeit nicht korrekt (HTTP '.$httpCode.'). Bitte später erneut prüfen.', 'normalized'=>$normalized, 'http_code'=>$httpCode];
        }

        if (stripos((string)$response, '<soap:Fault') !== false || stripos((string)$response, ':Fault') !== false) {
            $fault = \App\Services\ViesVatService::extractTag((string)$response, 'faultstring');
            return ['ok'=>false, 'valid'=>false, 'message'=>'VIES-Fehler: '.($fault ?: 'Prüfung nicht möglich.'), 'normalized'=>$normalized, 'raw_fault'=>$fault];
        }

        $validRaw = strtolower(\App\Services\ViesVatService::extractTag((string)$response, 'valid'));
        $valid = in_array($validRaw, ['true','1'], true);
        $name = \App\Services\VatRegistryValueService::cleanRegistryValue(\App\Services\ViesVatService::extractTag((string)$response, 'name'));
        $address = \App\Services\VatRegistryValueService::cleanRegistryValue(\App\Services\ViesVatService::extractTag((string)$response, 'address'), true);
        $address = $address !== '' ? \App\Services\VatRegistryValueService::displayNormalizeAddress($address) : '';
        $requestDate = \App\Services\VatRegistryValueService::normalizeRequestDate(\App\Services\ViesVatService::extractTag((string)$response, 'requestDate'));
        $nameAvailable = $name !== '';
        $addressAvailable = $address !== '';
        $companyDataAvailable = $nameAvailable || $addressAvailable;

        return [
            'ok' => true,
            'valid' => $valid,
            'message' => $valid
                ? ($companyDataAvailable
                    ? 'UID ist laut VIES gültig. Verfügbare Firmendaten wurden bereitgestellt.'
                    : 'UID ist laut VIES gültig. Der zuständige Mitgliedstaat stellt über VIES keine Firmenstammdaten bereit.')
                : 'UID ist laut VIES ungültig.',
            'normalized' => $normalized,
            'country_code' => $countryCode,
            'vat_number' => $vatNumber,
            'uid' => $countryCode.$vatNumber,
            'name' => $name,
            'address' => $address,
            'name_available' => $nameAvailable,
            'address_available' => $addressAvailable,
            'company_data_available' => $companyDataAvailable,
            'request_date' => $requestDate,
            'request_date_display' => \App\Services\VatRegistryValueService::requestDateDisplay($requestDate),
        ];
    }
}
