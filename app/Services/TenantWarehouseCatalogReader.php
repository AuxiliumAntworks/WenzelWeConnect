<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\OfferReadMode;
use App\Tenancy\TenantCustomerDefaults;
use DomainException;
use PDO;

/** Connects module types and their units to the catalog maintained by tenant settings. */
final class TenantWarehouseCatalogReader
{
    private const PREFIX = 'warehouse_logistics_';
    private const KEYS = ['locations_json', 'services_json', 'module_types_text', 'unit_options_text', 'storage_types_text'];
    private static ?\WeakMap $cache = null;
    /** Tenant of a verified public binding while its PDF is resolved (no session workspace there). */
    private static ?int $bound = null;

    /**
     * Decision C11 on the public customer link (05.11.2026): the PDF service resolution of a link-bound offer reads
     * the warehouse catalog of the offer's tenant. Only catalog reads inside $run are affected - no permission,
     * session or workspace context changes.
     */
    public static function within(int $tenant, callable $run): mixed
    {
        if ($tenant < 1) { throw new DomainException('Ungültiger Mandant für Lagerlogistik.'); }
        $previous = self::$bound;
        self::$bound = $tenant;
        try { return $run(); } finally { self::$bound = $previous; }
    }

    public static function contains(string $key): bool
    {
        return str_starts_with($key, self::PREFIX)
            // GM-3a (26.11.2026): storage types also come from the tenant catalog (legacy owner: identical values, checked live).
            && in_array(substr($key, strlen(self::PREFIX)), ['module_types_text', 'unit_options_text', 'storage_types_text'], true);
    }

    public static function active(PDO $pdo): bool
    {
        if (DatabaseSchema::cachedTableExists($pdo, 'tenant_warehouse_catalogs')) { return true; }
        if (OfferReadMode::enabled()) { throw new DomainException('Mandantenkatalog für Lagerlogistik ist noch nicht installiert.'); }
        return false;
    }

    public static function read(PDO $pdo, string $key, string $default = '', ?int $tenant = null): string
    {
        if (!self::contains($key) && !in_array($key, ['warehouse_logistics_locations_json','warehouse_logistics_external_locations_json'], true)) { throw new \InvalidArgumentException('Unbekannte Lagerlogistik-Einstellung.'); }
        // The operational legacy path belongs to Wenzel. Pilot callers resolve their
        // verified context, and explicitly captured PDF catalogs remain independent.
        $tenant ??= self::$bound ?? (new TenantCustomerDefaults($pdo))->currentTenant();
        if ($tenant < 1) { throw new DomainException('Ungültiger Mandant für Lagerlogistik.'); }
        self::$cache ??= new \WeakMap();
        $connection = self::$cache[$pdo] ?? [];
        if (!isset($connection[$tenant])) {
            $query = $pdo->prepare('SELECT c.values_json FROM tenant_warehouse_catalogs c JOIN app_tenants t ON t.id=c.tenant_id WHERE c.tenant_id=?');
            $query->execute([$tenant]);
            $raw = $query->fetchColumn();
            if ($raw === false) { throw new DomainException('Lagerlogistik ist für diesen Mandanten noch nicht eingerichtet.'); }
            if (!is_string($raw) || $raw === '' || strlen($raw) > 500_000) { throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.'); }
            try { $values = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
            catch (\JsonException $error) { throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.', 0, $error); }
            if (!is_array($values) || array_is_list($values) || array_diff(array_keys($values), [...self::KEYS, 'external_locations_json'])) {
                throw new DomainException('Ungültiger Lagerlogistik-Katalogstand.');
            }
            foreach (self::KEYS as $field) {
                if (!is_string($values[$field] ?? null) || strlen($values[$field]) > 200_000) {
                    throw new DomainException('Unvollständiger Lagerlogistik-Katalogstand.');
                }
            }
            $values['external_locations_json'] ??= '[]';
            if (!is_string($values['external_locations_json']) || strlen($values['external_locations_json']) > 200_000) throw new DomainException('Ungültige externe Lagerorte.');
            $connection[$tenant] = $values;
            self::$cache[$pdo] = $connection;
        }
        $value = $connection[$tenant][substr($key, strlen(self::PREFIX))];
        return $value !== '' ? $value : $default;
    }

    public static function forget(PDO $pdo): void
    {
        if (self::$cache !== null) { unset(self::$cache[$pdo]); }
    }
}
