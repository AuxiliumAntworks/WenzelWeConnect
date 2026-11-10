<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Http\TenantAreaBoundary;

/**
 * User decision 09.11.2026: in a further tenant (not the legacy owner) navigation entries and header/footer actions whose
 * target is closed there are not shown. Same rule as the blocking page (TenantAreaBoundary::opens); after an area release
 * they appear automatically. The legacy owner and requests without tenant context get every entry unchanged.
 */
final class TenantNavigationFilter
{
    public static function active(): bool
    {
        $context = TenantRequestContext::current();
        return $context !== null && !$context['legacy_owner'];
    }

    public static function allows(string $href): bool
    {
        if (!self::active()) return true;
        $path = (string)(parse_url($href, PHP_URL_PATH) ?: $href);
        $path = $path === '/' ? '/' : rtrim($path, '/');
        // The dashboard leads to the tenant start page (TenantAreaBoundary::enforce).
        return $path === '/system' || TenantAreaBoundary::opens($path);
    }

    /** @param list<array{0:string}> $items */
    public static function items(array $items): array
    {
        if (!self::active()) return $items;
        return array_values(array_filter($items, static fn(array $item): bool => self::allows((string)$item[0])));
    }

    /** Navigation groups as built by TenantMenuPresentation; empty sections are dropped. */
    public static function navigation(array $navigation): array
    {
        if (!self::active()) return $navigation;
        foreach ($navigation as $group => $definition) {
            $sections = [];
            foreach ((array)($definition['sections'] ?? []) as $label => $items) {
                $items = self::items((array)$items);
                if ($items) $sections[$label] = $items;
            }
            $navigation[$group]['sections'] = $sections;
        }
        return $navigation;
    }

    /** Link of a menu parent: unchanged when open, else the first open entry; null hides the parent. */
    public static function parent(string $href, array $sections): ?string
    {
        if (!self::active() || self::allows($href)) return $href;
        foreach ($sections as $items) foreach ((array)$items as $item) return (string)$item[0];
        return null;
    }

    /** Mobile groups without any entry are dropped (the user group always stays). */
    public static function mobileGroups(array $groups): array
    {
        if (!self::active()) return $groups;
        return array_filter($groups, static fn(array $group, string $key): bool => $key === 'user' || array_filter((array)$group['sections']) !== [], ARRAY_FILTER_USE_BOTH);
    }
}
