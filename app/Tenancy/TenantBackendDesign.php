<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * User decision 09.11.2026: in the backend of a tenant header, footer, colours, logos and favicon follow that tenant's
 * design profile (base profile + own values, as in WeMail). Presentation only: no rights, releases or business values.
 * Grundmandant GM-3b-2 (26.11.2026): this applies to the legacy owner as well (its profile carries the values in effect
 * before). Requests without tenant context and design previews (an active TenantDesignParameterContext) keep their
 * previous values.
 */
final class TenantBackendDesign
{
    public const MEDIA = ['main_logo', 'main_logo_dark', 'site_favicon'];
    public const MEDIA_PATH = '/system/tenant-design-media';
    private static array $memo = [];

    /** @return array{tenant:int,name:string,values:array<string,mixed>}|null */
    public static function current(): ?array
    {
        if (TenantDesignParameterContext::active() || !TenantDesignParameters::enabled()) return null;
        $context = TenantRequestContext::current();
        if ($context === null) return null;
        $tenant = (int)$context['tenant'];
        if (!array_key_exists($tenant, self::$memo)) self::$memo[$tenant] = self::load(Database::pdo(), $tenant, (string)$context['name']);
        return self::$memo[$tenant];
    }

    /** Layout values of the current further tenant; the crawler policy stays operative (as in the design preview). */
    public static function settings(array $settings): array
    {
        $design = self::current();
        if ($design === null) return $settings;
        $result = TenantDesignParameterContext::within($design['tenant'], $design['values'], static fn(): array => TenantDesignParameterContext::layout($settings));
        if (array_key_exists('seo_noindex_nofollow', $settings)) $result['seo_noindex_nofollow'] = $settings['seo_noindex_nofollow'];
        else unset($result['seo_noindex_nofollow']);
        return $result;
    }

    /** null = previous URL applies. A missing logo renders empty instead of another company's logo. */
    public static function assetUrl(string $key, bool $blankWhenMissing = true): ?string
    {
        if (!in_array($key, self::MEDIA, true)) return null;
        $design = self::current();
        if ($design === null) return null;
        $sha = self::sha($design['values'], $key);
        if ($sha === '') return $blankWhenMissing ? 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>') : null;
        return self::MEDIA_PATH.'?'.http_build_query(['key'=>$key, 'v'=>substr($sha, 0, 16)]);
    }

    public static function name(string $fallback): string
    {
        return (string)(self::current()['name'] ?? $fallback);
    }

    /** Only media of the current further tenant; never accepts a tenant, hash or file from the request. */
    public static function media(PDO $pdo, string $key): ?array
    {
        if (!in_array($key, self::MEDIA, true)) throw new DomainException('Unbekanntes Markenmedium.');
        $design = self::current();
        if ($design === null) return null;
        $sha = self::sha($design['values'], $key);
        if ($sha === '') return null;
        $asset = (new TenantDesignParameterAssets($pdo, $design['tenant']))->read($sha);
        if (!in_array($asset['mime_type'], ['image/svg+xml', 'image/png', 'image/jpeg', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/gif'], true)) throw new DomainException('Ungültiges Markenmedium.');
        return $asset;
    }

    private static function sha(array $values, string $key): string
    {
        $sha = (string)($values['asset:'.$key] ?? '');
        if ($sha === '' && $key === 'main_logo_dark') $sha = (string)($values['asset:main_logo'] ?? '');
        return $sha;
    }

    private static function load(PDO $pdo, int $tenant, string $name): ?array
    {
        if (!DatabaseSchema::cachedTableExists($pdo, 'tenant_design_parameter_profiles')) return null;
        $s = $pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        try {
            $values = array_replace((array)json_decode((string)$row['base_values'], true, 512, JSON_THROW_ON_ERROR), (array)json_decode((string)($row['own_values'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR));
        } catch (\JsonException) {
            return null;
        }
        return ['tenant'=>$tenant, 'name'=>$name, 'values'=>$values];
    }

    /** Tests only. */
    public static function reset(): void { self::$memo = []; }
}
