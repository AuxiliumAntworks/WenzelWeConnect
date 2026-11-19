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
        // Nutzerauftrag 09.11.2026: verknüpfte Mandantenkonten gehören zum eigenen Profil (nur das eigene Konto).
        '/system/account-links/start', '/system/account-links/confirm', '/system/account-links/unlink',
        // User decision 09.11.2026: the current tenant's own logos/favicon in the backend.
        '/system/tenant-design-media',
    ];
    /**
     * User decision 09.11.2026: the user's own Microsoft mail accounts (connect/renew, mailboxes, default sender) are a
     * basic function in every tenant, as the personal sender of tenant offers. The data belongs to the user only; the
     * routes keep their own permission check. Calendar disconnect and the lead mail inbox stay in the leads area.
     */
    public const PERSONAL_MAIL = [
        '/system/leads/mail-accounts', '/system/leads/mail-accounts/add-mailbox', '/system/leads/mail-accounts/update-mailbox',
        '/system/leads/mail-accounts/remove-mailbox', '/system/leads/mail-accounts/set-default',
        '/system/leads/mail-accounts/set-default-sender', '/system/leads/mail-accounts/disconnect',
        '/system/leads/microsoft/connect', '/system/leads/microsoft/callback',
    ];
    /**
     * User decision 09.11.2026: the personal desk ("Mein Schreibtisch") is a basic function in every tenant. The routes keep
     * their login check; WorkspaceController only returns entries whose target is open in the current tenant.
     */
    public const PERSONAL_WORKSPACE = ['/system/workspace/search', '/system/workspace/pins', '/system/workspace/today'];
    /** Path prefixes of the business areas; only routes marked tenantReady can open them. */
    // Paket C-II-c1/c2b (T5/T6, 06.11.2026): the offer settings overview and the tenant-maintained offer settings belong to the
    // offers area; only their explicitly tenant-ready routes open, every other settings page stays closed.
    // Nutzerauftrag 19.11.2026: Umsatzmodul als eigener Fachbereich (Freigabe „Umsätze“, TenantRevenueAccess).
    private const AREA_PREFIXES = ['offers'=>['/system/offers','/system/settings/offers','/system/settings/text-templates','/system/settings/pdf-templates','/system/settings/blocks'], 'tenders'=>['/system/tenders'], 'customers'=>['/system/customers','/system/customer-contact','/system/customer-contacts','/system/customer-address','/system/customer-addresses','/system/load-securing'], 'revenue'=>['/system/revenue']];

    public static function enforce(string $path, bool $tenantReady): bool
    {
        $context = TenantRequestContext::current();
        if ($context === null || $context['legacy_owner']) return true;
        if ($path === '/system') { header('Location: /system/tenant-home', true, 303); return false; }
        if (self::basic($path)) return true;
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
        // Decision D12 (12.11.2026): a link is only open if both route boundaries let the request pass.
        if (!TenantOfferRouteBoundary::opens($path)) return false;
        $context = TenantRequestContext::current();
        if ($context === null || $context['legacy_owner']) return true;
        if (self::basic($path)) return true;
        $area = self::area($path);
        // Same rule as enforce(): the target route itself must be tenant-ready (unknown/prefix paths: area rule only).
        return $area !== null && $context['areas'][$area] && Router::tenantReadyPath($path) !== false
            && !TenantOfferRouteBoundary::deliveryClosed((string)parse_url($path, PHP_URL_PATH));
    }

    private static function basic(string $path): bool
    {
        return in_array($path, self::NEUTRAL, true) || in_array($path, self::PERSONAL_MAIL, true) || in_array($path, self::PERSONAL_WORKSPACE, true);
    }

    public static function area(string $path): ?string
    {
        foreach (self::AREA_PREFIXES as $area => $prefixes) {
            foreach ($prefixes as $prefix) if ($path === $prefix || str_starts_with($path, $prefix.'/')) return $area;
        }
        return null;
    }
}
