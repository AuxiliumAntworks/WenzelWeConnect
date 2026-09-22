<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Core\Env;
use App\Services\OfferSettingStore;

final class MicrosoftLoginConfig
{
    public static function redirectUri(array $server): string {
        $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $server['HTTP_HOST'] ?? 'localhost';
        $base = Env::get('APP_URL', $scheme . '://' . $host);
        // Keep the registered Entra redirect_uri stable; bootstrap forwards the callback to /system.
        return rtrim($base, '/') . '/admin/login/microsoft/callback';
    }

    public static function tenant(PDO $pdo): string {
        $tenant = trim((string)OfferSettingStore::get($pdo, 'auth_m365_tenant_id', 'common'));
        return $tenant !== '' ? $tenant : 'common';
    }

    public static function scope(): string {
        return 'openid email profile User.Read';
    }

    public static function isEnabled(PDO $pdo): bool {
        return OfferSettingStore::get($pdo, 'auth_m365_enabled', '0') === '1';
    }

    public static function allowedDomain(PDO $pdo, string $email): bool {
        $domainsRaw = trim((string)OfferSettingStore::get($pdo, 'auth_m365_allowed_domains', ''));
        if ($domainsRaw === '') { return true; }
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
        if ($domain === '') { return false; }
        $allowed = array_filter(array_map(static fn($v) => strtolower(trim($v)), preg_split('/[,;\s]+/', $domainsRaw) ?: []));
        return in_array($domain, $allowed, true);
    }
}
