<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class HmrcVatTokenService
{
    public static function clearCachedToken(PDO $pdo): void {
        foreach ([
            'hmrc_vat_access_token_encrypted',
            'hmrc_vat_access_token_expires_at',
            'hmrc_vat_access_token_client_hash',
        ] as $key) {
            \App\Services\OfferSettingStore::save($pdo, $key, '', 'text', 'HMRC VAT Token-Cache', 'Interner, automatisch verwalteter OAuth-Token-Cache. Nicht manuell ändern.');
        }
    }

    public static function accessToken(PDO $pdo, array $config, ?callable $http = null): array {
        $http ??= [VatHttpClient::class, 'request'];
        $cacheKey = (string)($config['client_hash'] ?? '');

        $storedHash = trim((string)OfferSettingStore::get($pdo, 'hmrc_vat_access_token_client_hash', ''));
        $expiresAt = (int)OfferSettingStore::get($pdo, 'hmrc_vat_access_token_expires_at', '0');
        $storedToken = trim((string)OfferSettingStore::get($pdo, 'hmrc_vat_access_token_encrypted', ''));
        if ($storedHash !== '' && hash_equals($storedHash, $cacheKey) && $expiresAt > time() + 120 && $storedToken !== '') {
            $token = \App\Services\HmrcVatCipher::decrypt($pdo, $storedToken);
            if ($token !== '') {
                return ['ok'=>true, 'access_token'=>$token, 'cached'=>true];
            }
        }

        $body = http_build_query([
            'client_secret' => (string)($config['client_secret'] ?? ''),
            'client_id' => (string)($config['client_id'] ?? ''),
            'grant_type' => 'client_credentials',
            'scope' => 'read:vat',
        ], '', '&', PHP_QUERY_RFC3986);
        $response = $http('POST', rtrim((string)$config['base_url'], '/').'/oauth/token', [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json',
            'User-Agent: Wenzel-WeConnect/1.0 HMRC-VAT-Check',
            'Content-Length: '.strlen($body),
        ], $body, 20);
        $data = json_decode((string)$response['body'], true);
        $data = is_array($data) ? $data : [];
        if ((int)$response['http_code'] < 200 || (int)$response['http_code'] >= 300 || trim((string)($data['access_token'] ?? '')) === '') {
            $code = trim((string)($data['error'] ?? $data['code'] ?? ''));
            $message = trim((string)($data['error_description'] ?? $data['message'] ?? $response['error'] ?? ''));
            return [
                'ok'=>false,
                'http_code'=>(int)$response['http_code'],
                'error_code'=>$code,
                'message'=>'HMRC-OAuth-Anmeldung fehlgeschlagen'.($code !== '' ? ' ('.$code.')' : '').($message !== '' ? ': '.$message : '.'),
            ];
        }

        $token = trim((string)$data['access_token']);
        $expiresIn = max(300, (int)($data['expires_in'] ?? 14400));
        $expiresAt = time() + $expiresIn - 120;
        \App\Services\OfferSettingStore::save($pdo, 'hmrc_vat_access_token_encrypted', \App\Services\HmrcVatCipher::encrypt($pdo, $token), 'text', 'HMRC VAT Access Token', 'Verschlüsselter, automatisch erneuerter OAuth-Token. Nicht manuell ändern.');
        \App\Services\OfferSettingStore::save($pdo, 'hmrc_vat_access_token_expires_at', (string)$expiresAt, 'number', 'HMRC VAT Token gültig bis', 'Interner Ablaufzeitpunkt des OAuth-Tokens.');
        \App\Services\OfferSettingStore::save($pdo, 'hmrc_vat_access_token_client_hash', $cacheKey, 'text', 'HMRC VAT Token-Konfiguration', 'Interner Fingerprint der zugehörigen HMRC-Konfiguration.');
        return ['ok'=>true, 'access_token'=>$token, 'cached'=>false, 'expires_at'=>$expiresAt];
    }
}
