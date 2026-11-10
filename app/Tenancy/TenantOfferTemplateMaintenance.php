<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use App\Core\DatabaseSchema;
use DomainException;
use InvalidArgumentException;
use PDO;

/**
 * Paket C-II-c1 (decisions T1, T4, T5, T7; 06.11.2026): text templates and PDF templates are maintained per tenant on
 * the existing settings pages. In the tenant offer path only the workspace tenant's own rows are listed and changed
 * (for the legacy owner also its still unregistered rows), by its offer administrators or active global sysadmins.
 * New rows belong to the creating tenant; on the previous path to the legacy owner. Wenzel's previous path keeps its
 * rule (LegacyOfferResourceFilter::condition) and needs no administration right beyond the existing page right.
 */
final class TenantOfferTemplateMaintenance
{
    private const KINDS = ['template','text_template'];

    /** Workspace tenant of the tenant offer path, null on the previous path or without a selected workspace. */
    public static function tenant(): ?int
    {
        if (!self::active()) return null;
        return LegacyOfferTenantGate::tenant();
    }

    /** T7: offer administration of the tenant (or active global sysadmin); 403 and stop otherwise. */
    public static function requireAdministration(): void
    {
        $tenant = self::tenant();
        if ($tenant === null) return;
        try {
            (new TenantAdministrationAuthority(Database::pdo()))->requireScope((int)(\App\Auth\Auth::user()['id'] ?? 0), $tenant, 'offers', 3);
        } catch (DomainException $error) {
            http_response_code(403);
            header('Cache-Control: no-store');
            exit(\e('Die Pflege der Vorlagen ist im aktuellen Mandanten nur für die Angebots-Administration freigegeben.'));
        }
    }

    /**
     * Tenant offer path with a selected workspace. Without one (only possible locally, where the offer mode does not
     * depend on a released workspace) the pages keep their previous behaviour instead of refusing access.
     */
    public static function active(): bool
    {
        return LegacyOfferTenantGate::active() && TenantRequestContext::current() !== null;
    }

    /**
     * Decision T6: workspace of a further tenant (not the legacy owner, which maintains the shared block library) in the
     * tenant offer path.
     */
    public static function furtherTenant(): bool
    {
        $context = TenantRequestContext::current();
        return self::active() && $context !== null && !$context['legacy_owner'];
    }

    /** Own rows for "<alias>.id": tenant path own (legacy owner: also unregistered), previous path unchanged condition. */
    public static function own(PDO $pdo, string $kind, string $alias): string
    {
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unbekannte Vorlagenart.');
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new InvalidArgumentException('Ungültiger Tabellenalias.');
        $tenant = self::tenant();
        if ($tenant === null) return LegacyOfferResourceFilter::condition($pdo, $kind, $alias);
        $owned = 'EXISTS(SELECT 1 FROM tenant_offer_resources own_resource WHERE own_resource.resource_kind=\''.$kind.'\' AND own_resource.resource_id='.$alias.'.id AND own_resource.owner_tenant_id='.$tenant.')';
        if ($tenant !== TenantLegacyOwner::id($pdo)) return ' AND '.$owned;
        return ' AND ('.$owned.' OR NOT EXISTS(SELECT 1 FROM tenant_offer_resources any_resource WHERE any_resource.resource_kind=\''.$kind.'\' AND any_resource.resource_id='.$alias.'.id))';
    }

    /**
     * Decision T8 (06.11.2026): tenant tabs on the text template and letterhead pages. A further tenant's workspace
     * offers only that tenant; otherwise the legacy owner (existing page right) plus every tenant whose offer
     * administration the actor holds (active global sysadmin: all tenants with access).
     * @return list<array{id:int,name:string}>
     */
    /** Tenant administration schema present (otherwise the pages keep their previous behaviour without tabs). */
    public static function tabsReady(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'tenant_offer_resources')
            && DatabaseSchema::tableExists($pdo, 'tenant_permission_administrators')
            && DatabaseSchema::hasColumn($pdo, 'app_tenants', 'access_enabled');
    }

    public static function contexts(PDO $pdo, int $actor): array
    {
        $legacy = TenantLegacyOwner::id($pdo);
        if (self::furtherTenant()) {
            $tenant = (int)self::tenant();
            $s = $pdo->prepare('SELECT id,name FROM app_tenants WHERE id=?');$s->execute([$tenant]);
            return array_map(static fn(array $r): array => ['id'=>(int)$r['id'],'name'=>(string)$r['name']], $s->fetchAll(PDO::FETCH_ASSOC));
        }
        $authority = new TenantAdministrationAuthority($pdo);
        // An active global sysadmin administers every tenant, also one still in setup (same as the design settings);
        // others need the tenant's offer administration (which requires an enabled tenant).
        $sysadmin = \App\Auth\SysadminAccess::allows($pdo, $actor);
        $result = [];
        foreach ($pdo->query('SELECT id,name,access_enabled FROM app_tenants ORDER BY id='.$legacy.' DESC, name, id')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['id'];
            if ($id !== $legacy && !$sysadmin) {
                if (!(int)$row['access_enabled']) continue;
                try { $authority->requireScope($actor, $id, 'offers', 3); } catch (DomainException) { continue; }
            }
            $result[] = ['id'=>$id, 'name'=>(string)$row['name']];
        }
        return $result;
    }

    /** Selected tab: the requested tenant if offered, otherwise the workspace tenant, otherwise the first offered. */
    public static function selected(PDO $pdo, int $actor, array $contexts): int
    {
        $ids = array_map(static fn(array $c): int => $c['id'], $contexts);
        if ($ids === []) throw new DomainException('Keine Verwaltungsberechtigung für Vorlagen.');
        $requested = filter_var($_GET['tenant'] ?? null, FILTER_VALIDATE_INT);
        if ($requested !== false && $requested !== null && !in_array($requested, $ids, true)) throw new DomainException('Dieser Mandant ist hier nicht verwaltbar.');
        if (is_int($requested)) return $requested;
        $workspace = self::tenant() ?? TenantLegacyOwner::id($pdo);
        return in_array($workspace, $ids, true) ? $workspace : $ids[0];
    }

    /** T7 for the selected tenant: offer administration (legacy owner on the previous path: existing page right). */
    public static function requireTenant(PDO $pdo, int $actor, int $tenant): void
    {
        if ($tenant === TenantLegacyOwner::id($pdo) && !self::active()) return;
        if (\App\Auth\SysadminAccess::allows($pdo, $actor)) return;
        try { (new TenantAdministrationAuthority($pdo))->requireScope($actor, $tenant, 'offers', 3); }
        catch (DomainException) {
            http_response_code(403);
            header('Cache-Control: no-store');
            exit(\e('Die Pflege der Vorlagen ist für diesen Mandanten nur für die Angebots-Administration freigegeben.'));
        }
    }

    /** Own rows of the selected tenant: legacy owner as on the previous path (own and unregistered), others owned. */
    public static function ownFor(PDO $pdo, string $kind, string $alias, int $tenant): string
    {
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unbekannte Vorlagenart.');
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new InvalidArgumentException('Ungültiger Tabellenalias.');
        if ($tenant === TenantLegacyOwner::id($pdo)) return LegacyOfferResourceFilter::condition($pdo, $kind, $alias);
        return ' AND EXISTS(SELECT 1 FROM tenant_offer_resources own_resource WHERE own_resource.resource_kind=\''.$kind.'\' AND own_resource.resource_id='.$alias.'.id AND own_resource.owner_tenant_id='.$tenant.')';
    }

    /** Shared tenant tabs (wc-tenant-switcher), same markup as the design and numbering settings. */
    public static function tabs(array $contexts, int $selected, string $path, string $label): string
    {
        $html = '<div class="w-tabs-shell"><nav class="w-tabs-nav wc-tenant-switcher" aria-label="'.\e($label).'">';
        foreach ($contexts as $context) {
            $html .= '<a class="w-tab-button" href="'.\e($path.'?tenant='.$context['id']).'"'.($context['id'] === $selected ? ' aria-current="page"' : '').'>'.\e($context['name']).'</a>';
        }
        return $html.'</nav></div>';
    }

    /** T4: a new row belongs to the creating tenant (previous path: the legacy owner). */
    public static function register(PDO $pdo, string $kind, int $id, ?int $owner = null): void
    {
        if (!in_array($kind, self::KINDS, true)) throw new InvalidArgumentException('Unbekannte Vorlagenart.');
        if ($id < 1 || !DatabaseSchema::tableExists($pdo, 'tenant_offer_resources')) return;
        $owner ??= self::tenant() ?? TenantLegacyOwner::id($pdo);
        $pdo->prepare('INSERT IGNORE INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) VALUES(?,?,?)')->execute([$kind, $id, $owner]);
    }
}
