<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Tenancy\TenantDomain;
use App\Tenancy\TenantDesignParameterAssets;
use App\Tenancy\TenantDesignParameterCatalog;
use PDO;

/** Public presentation for the explicitly assigned WeMail login; never grants access. */
final class LoginBranding
{
    public static function applies(array $server): bool
    {
        return (int)(self::domain($server)['login_branding'] ?? 0) === 1;
    }

    /** Exclusive assignment of the request host (ports 80/443 only, as for link resolution). */
    private static function domain(array $server, ?PDO $pdo = null): ?array
    {
        $host = (string)($server['HTTP_HOST'] ?? '');
        if (!preg_match('/^([a-z0-9.-]+)(?::(?:80|443))?$/iD', $host, $match)) return null;
        return TenantDomain::exclusive($match[1], $pdo);
    }

    public static function authPage(array $server): bool
    {
        $path = rawurldecode((string)parse_url((string)($server['REQUEST_URI'] ?? ''), PHP_URL_PATH));
        return self::applies($server) && preg_match('~^/(?:system|admin)/(?:login|2fa|device)(?:/|$)~D', $path) === 1;
    }

    public static function load(PDO $pdo): array
    {
        $domain = self::domain($_SERVER, $pdo);
        if ((int)($domain['login_branding'] ?? 0) !== 1) throw new \DomainException('Login-Design nicht eingerichtet.');
        $s = $pdo->prepare('SELECT t.id,t.name,b.values_json base_values,p.values_json own_values FROM app_tenants t LEFT JOIN tenant_design_parameter_profiles b ON b.scope_id=0 LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=t.id WHERE t.id=?');
        $s->execute([(int)$domain['tenant_id']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new \DomainException('Login-Design nicht eingerichtet.');
        $values = array_replace(json_decode($row['base_values'] ?? '{}', true, 512, JSON_THROW_ON_ERROR), json_decode($row['own_values'] ?? '{}', true, 512, JSON_THROW_ON_ERROR));
        return ['id'=>(int)$row['id'], 'name'=>(string)$row['name'], 'values'=>$values];
    }

    public static function settings(array $settings): array
    {
        if (!self::authPage($_SERVER)) return $settings;
        header('Cache-Control: private, no-store');
        try {
            $design = self::load(Database::pdo());
            // Only visual settings: no permissions, credentials or operational switches.
            $values = array_intersect_key($design['values'], array_flip([
                'admin_brand_title','admin_brand_subtitle','login_brand_subtitle','login_logo_height',
                'color_primary','color_background_dark','color_background_light','color_text','color_surface','font_family',
            ]));
            $values = array_filter($values, static fn($value) => $value !== null);
            $values = TenantDesignParameterCatalog::validate($values);
            return array_replace($settings, ['admin_brand_title'=>$design['name']], $values);
        } catch (\Throwable) {
            // A missing profile must not impersonate Wenzel or expose diagnostics.
            return array_replace($settings, ['admin_brand_title'=>(string)(self::domain($_SERVER)['name'] ?? ''),'admin_brand_subtitle'=>'','login_brand_subtitle'=>'Backend-Zugang']);
        }
    }

    public static function assetUrl(string $key, string $fallback): string
    {
        if (!self::authPage($_SERVER)) return $fallback;
        $path = match ($key) {
            'main_logo'=>'/asset/login-logo',
            'login_background_image'=>'/asset/login-background',
            'site_favicon'=>'/asset/favicon',
            default=>throw new \DomainException('Unbekanntes Loginmedium.'),
        };
        try { $design = self::load(Database::pdo()); $version = hash('sha256', (string)($design['values']['asset:'.$key] ?? '')); }
        catch (\Throwable) { $version = 'unavailable'; }
        return $path.'?v=login-'.$version;
    }

    public static function subtitle(): string
    {
        if (!self::applies($_SERVER)) return 'Wenzel Angebots- und Kalkulationstool';
        $s = self::settings([]);
        return trim((string)($s['admin_brand_subtitle'] ?? '')) ?: (string)($s['admin_brand_title'] ?? (self::domain($_SERVER)['name'] ?? ''));
    }

    /** Only current, host-bound public login media; never accepts an ID, hash or key from a request. */
    public static function media(PDO $pdo, string $key): ?array
    {
        if (!in_array($key, ['main_logo','login_background_image','site_favicon'], true)) throw new \DomainException('Unbekanntes Loginmedium.');
        $design = self::load($pdo);
        $sha = (string)($design['values']['asset:'.$key] ?? '');
        if ($sha === '') return null;
        $asset = (new TenantDesignParameterAssets($pdo, $design['id']))->read($sha);
        if (!in_array($asset['mime_type'], ['image/svg+xml','image/png','image/jpeg','image/webp'], true)) throw new \DomainException('Ungültiges Loginmedium.');
        return $asset;
    }

    public static function outputMedia(string $key): never
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        try { $asset = self::media(Database::pdo(), $key); } catch (\Throwable) { $asset = null; }
        if (!$asset) { http_response_code(404); exit('Not found'); }
        header('Content-Type: '.$asset['mime_type']);
        echo $asset['contents'];
        exit;
    }
}
