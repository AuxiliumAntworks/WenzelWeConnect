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
        $base = (string)Env::get('APP_URL', $scheme . '://' . $host);
        // Keep the registered Entra redirect_uri stable; bootstrap forwards the callback to /system.
        // A login started on a registered tenant domain returns to that domain (its session holds the OAuth state);
        // every other host keeps APP_URL. The tenant domain's redirect_uri must be registered in Entra as well.
        $tenantHost = self::registeredTenantHost((string)$host, $base);
        if ($tenantHost !== null) {
            $base = (parse_url($base, PHP_URL_SCHEME) ?: 'https') . '://' . $tenantHost;
        }
        return rtrim($base, '/') . '/admin/login/microsoft/callback';
    }

    /** Request host if it is an entry or additional domain of a tenant (not the APP_URL host itself); otherwise null. */
    private static function registeredTenantHost(string $host, string $appUrl): ?string {
        try {
            $host = \App\Tenancy\TenantDomain::normalize((string)preg_replace('/:\d+$/', '', $host));
        } catch (\InvalidArgumentException) {
            return null;
        }
        if ($host === null || $host === strtolower((string)parse_url($appUrl, PHP_URL_HOST))) return null;
        $pdo = \App\Core\Database::optionalPdo();
        if ($pdo === null) return null;
        try {
            $sql = [];
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'app_tenants', 'entry_domain')) $sql[] = 'SELECT 1 FROM app_tenants WHERE entry_domain=?';
            if (\App\Core\DatabaseSchema::tableExists($pdo, 'tenant_domains')) $sql[] = 'SELECT 1 FROM tenant_domains WHERE domain=?';
            if (!$sql) return null;
            $s = $pdo->prepare(implode(' UNION ALL ', $sql) . ' LIMIT 1');
            $s->execute(array_fill(0, count($sql), $host));
            return $s->fetchColumn() ? $host : null;
        } catch (\Throwable) {
            return null;
        }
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
