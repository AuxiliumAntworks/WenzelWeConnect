<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    // v1128: Isolierter öffentlicher JSON-Endpunkt für das Anfrageformular.
    // Keine Admin-Session, keine Kundenlogik, keine Protokollierung, keine zentralen JSON-Helper.
    @ini_set('display_errors', '0');
    @ini_set('html_errors', '0');
    if (ob_get_level() === 0) { ob_start(); }

    $publicUidJsonSent = false;
    $publicUidJson = static function(array $payload, int $status = 200) use (&$publicUidJsonSent): void {
        $publicUidJsonSent = true;
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    register_shutdown_function(static function() use (&$publicUidJsonSent): void {
        if ($publicUidJsonSent) { return; }
        $error = error_get_last();
        if (!$error || !in_array((int)($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) { return; }
        error_log('public request uid-check fatal: '.($error['message'] ?? 'unknown').' in '.($error['file'] ?? '').':'.($error['line'] ?? ''));
        while (ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) {
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        echo json_encode([
            'ok' => false,
            'valid' => false,
            'message' => 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    });

    $normalizeUid = static function(string $uid, string $fallbackCountry = ''): array {
        $raw = strtoupper(trim($uid));
        $raw = preg_replace('/[^A-Z0-9]/', '', $raw) ?: '';
        $country = strtoupper(substr($raw, 0, 2));
        $number = substr($raw, 2);
        if (!preg_match('/^[A-Z]{2}$/', $country)) {
            $country = strtoupper(substr(preg_replace('/[^A-Z]/', '', $fallbackCountry) ?: '', 0, 2));
            $number = $raw;
        }
        if ($country === 'EL') { $country = 'GR'; }
        return ['country_code' => $country, 'vat_number' => $number, 'display' => $country.$number];
    };

    $extractXmlTag = static function(string $xml, string $tag): string {
        if (preg_match('/<(?:\w+:)?'.preg_quote($tag, '/').'\b[^>]*>(.*?)<\/(?:\w+:)?'.preg_quote($tag, '/').'>/is', $xml, $m)) {
            return html_entity_decode(trim(strip_tags((string)$m[1])), ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        return '';
    };

    $checkVies = static function(string $uid, string $fallbackCountry = '') use ($normalizeUid, $extractXmlTag): array {
        $normalized = $normalizeUid($uid, $fallbackCountry);
        $countryCode = (string)$normalized['country_code'];
        $vatNumber = (string)$normalized['vat_number'];
        if (!preg_match('/^[A-Z]{2}$/', $countryCode) || $vatNumber === '') {
            return ['ok' => false, 'valid' => false, 'message' => 'Bitte eine gültige UID mit Länderkennzeichen eingeben, z. B. ATU12345678.', 'normalized' => $normalized];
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
            'User-Agent: Wenzel-Public-Request/1.0',
        ];

        $response = false;
        $httpCode = 0;
        $transportError = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            if (!$ch) {
                $transportError = 'HTTP-Client konnte nicht gestartet werden.';
            } else {
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $soap,
                    CURLOPT_HTTPHEADER => $headers,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_TIMEOUT => 18,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);
                $response = curl_exec($ch);
                $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($response === false) { $transportError = (string)curl_error($ch); }
            }
        } else {
            $context = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $soap, 'timeout' => 18]]);
            $response = @file_get_contents($endpoint, false, $context);
            foreach (wenzel_last_response_headers() as $line) {
                if (preg_match('/HTTP\/\S+\s+(\d+)/', (string)$line, $m)) { $httpCode = (int)$m[1]; break; }
            }
            if ($response === false) { $transportError = 'Keine Antwort vom VIES-Service erhalten.'; }
        }

        if ($response === false || trim((string)$response) === '') {
            return ['ok' => false, 'valid' => false, 'message' => 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.', 'normalized' => $normalized, 'http_code' => $httpCode, 'transport_error' => $transportError];
        }
        if ($httpCode >= 400) {
            return ['ok' => false, 'valid' => false, 'message' => 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.', 'normalized' => $normalized, 'http_code' => $httpCode];
        }
        if (stripos((string)$response, '<soap:Fault') !== false || stripos((string)$response, ':Fault') !== false) {
            $fault = $extractXmlTag((string)$response, 'faultstring');
            return ['ok' => false, 'valid' => false, 'message' => $fault !== '' ? 'VIES-Fehler: '.$fault : 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.', 'normalized' => $normalized, 'raw_fault' => $fault];
        }

        $validRaw = strtolower($extractXmlTag((string)$response, 'valid'));
        $valid = in_array($validRaw, ['true', '1'], true);
        $name = wenzel_vies_clean_registry_value($extractXmlTag((string)$response, 'name'));
        $address = wenzel_vies_clean_registry_value($extractXmlTag((string)$response, 'address'), true);
        $address = $address !== '' ? wenzel_vies_display_normalize_address($address) : '';
        $requestDate = wenzel_vies_normalize_request_date($extractXmlTag((string)$response, 'requestDate'));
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
                : 'Zur UID konnten keine gültigen Firmendaten geladen werden.',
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
            'request_date_display' => wenzel_vies_request_date_display($requestDate),
        ];
    };

    try {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $publicUidJson(['ok' => false, 'valid' => false, 'message' => 'Ungültige Anfrage.'], 200);
        }
        $uid = trim((string)($_POST['uid_number'] ?? $_POST['uid'] ?? ''));
        $fallbackCountry = trim((string)($_POST['country_code'] ?? $_POST['country'] ?? 'AT'));
        if ($uid === '') {
            $publicUidJson(['ok' => false, 'valid' => false, 'message' => 'Bitte zuerst eine UID-Nummer eingeben.'], 200);
        }
        $result = customer_vat_registry_check(Database::pdo(), $uid, $fallbackCountry);
        $parts = wenzel_public_request_parse_vies_address((string)($result['address'] ?? ''), (string)($result['country_code'] ?? $fallbackCountry));
        $result['form_data'] = [
            'company_name' => !empty($result['name_available']) ? (string)($result['name'] ?? '') : '',
            'street' => !empty($result['address_available']) ? (string)$parts['street'] : '',
            'zip' => !empty($result['address_available']) ? (string)$parts['zip'] : '',
            'city' => !empty($result['address_available']) ? (string)$parts['city'] : '',
            'country_code' => (string)($result['country_code'] ?? ($parts['country_code'] ?: strtoupper(substr($fallbackCountry, 0, 2)))),
            'uid_number' => (string)($result['uid'] ?? ($result['normalized']['display'] ?? $uid)),
            'company_data_available' => !empty($result['company_data_available']),
        ];
        $publicUidJson($result, 200);
    } catch (Throwable $e) {
        error_log('public request uid-check isolated failed: '.$e->getMessage());
        $publicUidJson([
            'ok' => false,
            'valid' => false,
            'message' => 'Firmendaten konnten nicht geladen werden. Bitte Daten manuell eingeben.',
        ], 200);
    }

};
