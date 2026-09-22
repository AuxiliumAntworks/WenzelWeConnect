<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

use RuntimeException;

final class M365SystemConnectionService
{
    public static function clientSecret(PDO $pdo): string {
        $encrypted=trim((string)OfferSettingStore::get($pdo,'offer_mail_m365_client_secret_encrypted',''));
        if($encrypted!==''){
            $plain=\App\Services\M365TokenCipher::decrypt($pdo, $encrypted);
            if($plain==='')throw new RuntimeException('Das verschlüsselte Microsoft-365-Client-Secret ist ungültig oder nicht mehr entschlüsselbar.');
            return $plain;
        }
        // Nur als Übergang bis zur kontrollierten Ausführung des Migrationswerkzeugs.
        return (string)OfferSettingStore::get($pdo,'offer_mail_m365_client_secret','');
    }

    public static function tenant(?PDO $pdo = null): string {
        $tenant = trim((string)($pdo ? OfferSettingStore::get($pdo,'offer_mail_m365_tenant_hint','common') : \App\Services\SettingsReader::offer($pdo, 'offer_mail_m365_tenant_hint', 'common')));
        return $tenant !== '' ? rawurlencode($tenant) : 'common';
    }

    public static function redirectUri(array $server): string {
        $base = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'app_url', ''));
        if ($base === '') {
            $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string)($server['HTTP_HOST'] ?? 'localhost');
            $base = $scheme . '://' . $host;
        }
        // Keep the registered Entra redirect_uri stable; bootstrap forwards the callback to /system.
        return rtrim($base, '/') . '/admin/settings/mail/oauth/callback';
    }

    public static function scope(): string {
        return 'openid email offline_access User.Read Mail.Send Mail.Send.Shared';
    }

    public static function exchangeCode(PDO $pdo, string $code, array $server): array {
        $clientId = trim((string)OfferSettingStore::get($pdo,'offer_mail_m365_client_id', ''));
        $clientSecret = \App\Services\M365SystemConnectionService::clientSecret($pdo);
        if ($clientId === '' || $clientSecret === '') { throw new RuntimeException('Client ID und Client Secret müssen gespeichert sein.'); }
        return \App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.\App\Services\M365SystemConnectionService::tenant($pdo).'/oauth2/v2.0/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => \App\Services\M365SystemConnectionService::redirectUri($server),
            'scope' => \App\Services\M365SystemConnectionService::scope(),
        ]);
    }

    public static function refreshToken(PDO $pdo): string {
        $clientId = trim((string)OfferSettingStore::get($pdo,'offer_mail_m365_client_id', ''));
        $clientSecret = \App\Services\M365SystemConnectionService::clientSecret($pdo);
        $refresh = (string)OfferSettingStore::get($pdo, 'offer_mail_m365_refresh_token', '');
        if ($clientId === '' || $clientSecret === '' || $refresh === '') { throw new RuntimeException('Microsoft Graph OAuth ist nicht vollständig verbunden.'); }
        $token = \App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.\App\Services\M365SystemConnectionService::tenant($pdo).'/oauth2/v2.0/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh,
            'scope' => \App\Services\M365SystemConnectionService::scope(),
        ]);
        if (!empty($token['access_token'])) {
            \App\Services\OfferSettingStore::save($pdo, 'offer_mail_m365_access_token', (string)$token['access_token'], 'text', 'Microsoft Graph Access Token', 'Kurzlebiges Access Token.');
            \App\Services\OfferSettingStore::save($pdo, 'offer_mail_m365_token_expires_at', (string)(time() + (int)($token['expires_in'] ?? 3600) - 120), 'number', 'Microsoft Graph Token läuft ab', 'Unix timestamp.');
        }
        if (!empty($token['refresh_token'])) {
            \App\Services\OfferSettingStore::save($pdo, 'offer_mail_m365_refresh_token', (string)$token['refresh_token'], 'text', 'Microsoft Graph Refresh Token', 'Refresh Token für Systemmail-Adresse.');
        }
        return (string)($token['access_token'] ?? '');
    }

    public static function accessToken(PDO $pdo): string {
        $token = (string)OfferSettingStore::get($pdo, 'offer_mail_m365_access_token', '');
        $expires = (int)OfferSettingStore::get($pdo, 'offer_mail_m365_token_expires_at', '0');
        if ($token !== '' && $expires > time() + 60) { return $token; }
        return self::refreshToken($pdo);
    }
}
