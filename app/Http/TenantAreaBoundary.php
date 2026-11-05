<?php
declare(strict_types=1);
namespace App\Http;

use App\Tenancy\TenantRequestContext;

/**
 * User decision 13 (2026-11-02): outside the legacy owner, only released business areas on explicitly
 * tenant-ready routes and the listed basic functions are reachable. Default closed for every new route.
 */
final class TenantAreaBoundary
{
    /** Basic functions: tenant start page/switch, logout, own profile and view settings, device request. */
    public const NEUTRAL = [
        '/system/tenant-home', '/system/tenant-switch', '/system/logout',
        '/system/profile', '/system/profile/microsoft-photo', '/system/view-settings', '/system/device-requests/new',
    ];
    /** Path prefixes of the business areas; only routes marked tenantReady can open them. */
    private const AREA_PREFIXES = ['offers'=>['/system/offers'], 'tenders'=>['/system/tenders'], 'customers'=>['/system/customers','/system/customer-contact','/system/customer-contacts','/system/customer-address','/system/customer-addresses','/system/load-securing']];

    public static function enforce(string $path, bool $tenantReady): bool
    {
        $context = TenantRequestContext::current();
        if ($context === null || $context['legacy_owner']) return true;
        if ($path === '/system') { header('Location: /system/tenant-home', true, 303); return false; }
        if (in_array($path, self::NEUTRAL, true)) return true;
        $area = self::area($path);
        if ($tenantReady && $area !== null && $context['areas'][$area]) return true;
        http_response_code(403);
        header('Cache-Control: no-store');
        \App\Core\PageRuntime::markNewStructure();
        echo (new \App\Views\ViewRenderer())->render('tenancy/area-blocked', ['tenantName'=>$context['name']]);
        return false;
    }

    /** Same rule as enforce() for links in views (target routes of released areas are tenant-ready). */
    public static function opens(string $path): bool
    {
        $context = TenantRequestContext::current();
        if ($context === null || $context['legacy_owner']) return true;
        if (in_array($path, self::NEUTRAL, true)) return true;
        $area = self::area($path);
        // Same rule as enforce(): the target route itself must be tenant-ready (unknown/prefix paths: area rule only).
        return $area !== null && $context['areas'][$area] && Router::tenantReadyPath($path) !== false
            && !TenantOfferRouteBoundary::deliveryClosed((string)parse_url($path, PHP_URL_PATH));
    }

    public static function area(string $path): ?string
    {
        foreach (self::AREA_PREFIXES as $area => $prefixes) {
            foreach ($prefixes as $prefix) if ($path === $prefix || str_starts_with($path, $prefix.'/')) return $area;
        }
        return null;
    }
}
