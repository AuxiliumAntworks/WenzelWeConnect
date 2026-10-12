<?php
namespace App\Services;

use PDO;
use Throwable;

/** Active settings, cached per connection and table, including missing-key fallbacks. */
final class SettingsReader
{
    private static ?\WeakMap $cache = null;

    public static function offer(?PDO $pdo, string $key, string $default = '', ?int $tenant = null): string
    {
        if (\App\Tenancy\TenantDesignParameterContext::contains($key)) return \App\Tenancy\TenantDesignParameterContext::value($key,$default);
        if ($pdo && TenantWarehouseCatalogReader::contains($key) && TenantWarehouseCatalogReader::active($pdo)) return TenantWarehouseCatalogReader::read($pdo, $key, $default, $tenant);
        if ($pdo && TenantMailConfiguration::contains($key) && TenantMailConfiguration::active($pdo)) return TenantMailConfiguration::read($pdo,$key,$default,$tenant);
        if ($pdo && TenantMailTemplateStore::contains($key) && TenantMailTemplateStore::active($pdo)) { return TenantMailTemplateStore::read($pdo, $key, $default, $tenant); }
        return self::value($pdo, 'offer_settings', $key, $default);
    }

    public static function design(?PDO $pdo, string $key, string $default = ''): string
    {
        if (\App\Tenancy\TenantDesignParameterContext::contains($key)) return \App\Tenancy\TenantDesignParameterContext::value($key,$default);
        return self::value($pdo, 'design_settings', $key, $default);
    }

    private static function value(?PDO $pdo, string $table, string $key, string $default): string
    {
        $key = trim($key);
        if (!$pdo || $key === '') { return $default; }
        self::$cache ??= new \WeakMap();
        $connection = self::$cache[$pdo] ?? [];
        if (!array_key_exists($table, $connection)) {
            $connection[$table] = [];
            try {
                $stmt = $pdo->query('SELECT setting_key, setting_value FROM '.$table.' WHERE is_active=1');
                foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
                    $connection[$table][(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
                }
            } catch (Throwable) {}
        }
        if (!array_key_exists($key, $connection[$table])) {
            try {
                $stmt = $pdo->prepare('SELECT setting_value FROM '.$table.' WHERE setting_key=:k AND is_active=1 LIMIT 1');
                $stmt->execute([':k'=>$key]);
                $value = $stmt->fetchColumn();
                $connection[$table][$key] = $value === false || $value === null ? '' : (string)$value;
            } catch (Throwable) { $connection[$table][$key] = ''; }
        }
        self::$cache[$pdo] = $connection;
        return $connection[$table][$key] !== '' ? $connection[$table][$key] : $default;
    }
}
