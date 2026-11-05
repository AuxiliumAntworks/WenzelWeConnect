<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

/**
 * Decision V2 (05.11.2026): the public offer page of a customer link shows colours, logo and footer of the link's
 * tenant: base values (scope 0) overlaid with the tenant's own values, as in the design settings. Presentation only;
 * without a design profile the existing global presentation stays.
 */
final class TenantOfferPortalDesign
{
    private const LOGO_LIMIT = 1048576;

    public function __construct(private readonly PDO $pdo) {}

    /** @return array{values:array<string,mixed>,logo:?string}|null logo '' = show no logo */
    public function load(int $tenant): ?array
    {
        if ($tenant < 1 || !DatabaseSchema::cachedTableExists($this->pdo, 'tenant_design_parameter_profiles')) return null;
        $s = $this->pdo->prepare('SELECT b.values_json base_values,p.values_json own_values FROM tenant_design_parameter_profiles b LEFT JOIN tenant_design_parameter_profiles p ON p.scope_id=? WHERE b.scope_id=0');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $own = json_decode((string)($row['own_values'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR) ?: [];
        $values = array_replace(json_decode((string)$row['base_values'], true, 512, JSON_THROW_ON_ERROR) ?: [], $own);
        if ($tenant === TenantLegacyOwner::id($this->pdo)) return ['values'=>$values, 'logo'=>$this->logo($tenant, $values)];
        // Decision V5 (05.11.2026): without an own value a further tenant shows its name, no website/imprint links and
        // no logo - never the legacy owner's label, links or logo inherited from the base values or catalog defaults.
        $filled = static fn(string $key): bool => is_string($own[$key] ?? null) && trim($own[$key]) !== '';
        if (!$filled('customer_portal_footer_label')) {
            $s = $this->pdo->prepare('SELECT name FROM app_tenants WHERE id=?');$s->execute([$tenant]);
            $values['customer_portal_footer_label'] = (string)$s->fetchColumn();
        }
        foreach (['customer_portal_footer_text','customer_portal_footer_website_url','customer_portal_footer_imprint_url'] as $key) if (!$filled($key)) $values[$key] = '';
        return ['values'=>$values, 'logo'=>$this->logo($tenant, array_intersect_key($own, ['asset:main_logo_dark'=>true,'asset:main_logo'=>true])) ?? ''];
    }

    /** Renders within the tenant's design values; falls back to the unchanged global presentation. */
    public function render(int $tenant, callable $render): mixed
    {
        $design = $this->load($tenant);
        if ($design === null) return $render(null);
        return TenantDesignParameterContext::within($tenant, $design['values'], static fn() => $render($design['logo']), ['public_offer_portal'=>true]);
    }

    /** Before the link is verified only the request host is known: its single tenant's design, otherwise global. */
    public function renderForHost(string $host, callable $render): mixed
    {
        try {
            $codes = TenantDomain::tenants($host, \App\Core\Env::get('APP_ENV') === 'local', $this->pdo);
        } catch (Throwable) {
            $codes = [];
        }
        if (count($codes) !== 1) return $render(null);
        $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE code=? AND access_enabled=1');
        $s->execute([(string)$codes[0]]);
        $tenant = (int)$s->fetchColumn();
        return $tenant > 0 ? $this->render($tenant, $render) : $render(null);
    }

    /** Same order as the existing portal logo: dark logo first, then the main logo. Inline data URI, no extra route. */
    private function logo(int $tenant, array $values): ?string
    {
        foreach (['main_logo_dark','main_logo'] as $key) {
            $sha = $values['asset:'.$key] ?? null;
            if (!is_string($sha) || $sha === '') continue;
            try {
                $asset = (new TenantDesignParameterAssets($this->pdo, $tenant))->read($sha);
                $mime = (string)$asset['mime_type'];
                if (!in_array($mime, ['image/png','image/jpeg','image/webp','image/svg+xml'], true) || strlen((string)$asset['contents']) > self::LOGO_LIMIT) continue;
                return 'data:'.$mime.';base64,'.base64_encode((string)$asset['contents']);
            } catch (Throwable) {
                continue;
            }
        }
        return null;
    }
}
