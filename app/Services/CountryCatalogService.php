<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CountryCatalogService
{
    public static function options(PDO $pdo, bool $activeOnly = true, bool $fresh = false): array {
        static $caches;
        $caches ??= new \WeakMap();
        $cache = $caches[$pdo] ?? [];
        $key = $activeOnly ? 'active' : 'all';
        if (!$fresh && isset($cache[$key])) { return $cache[$key]; }
        $options = [];
        try {
            if (DatabaseSchema::tableExists($pdo, 'freight_countries')) {
                $where = '';
                if ($activeOnly && DatabaseSchema::hasColumn($pdo, 'freight_countries', 'is_active')) {
                    $where = ' WHERE is_active=1';
                }
                $columns = DatabaseSchema::columns($pdo, 'freight_countries');
                $orderParts = array_values(array_filter(['sort_order', 'name', 'country_code'], static fn(string $column): bool => isset($columns[$column])));
                $order = $orderParts ? ' ORDER BY '.implode(', ', $orderParts) : '';
                $stmt = $pdo->query('SELECT country_code, name FROM freight_countries' . $where . $order);
                if ($stmt) {
                    foreach ($stmt->fetchAll() as $row) {
                        $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                        $name = trim((string)($row['name'] ?? ''));
                        if ($code !== '') {
                            $options[$code] = $name !== '' ? ($name . ' (' . $code . ')') : $code;
                        }
                    }
                }
            }
        } catch (Throwable) {}
        if (!$options) {
            $options = ['AT'=>'Österreich (AT)', 'DE'=>'Deutschland (DE)', 'PL'=>'Polen (PL)'];
        }
        if ($fresh) { return $options; }
        return ($caches[$pdo] = array_replace($cache, [$key=>$options]))[$key];
    }

    public static function name(PDO $pdo, ?string $code): string {
        $code = \App\Services\VatNumberService::countryCodeNormalize((string)$code);
        if ($code === '') { return ''; }
        $options = \App\Services\CountryCatalogService::options($pdo, false);
        return CountryDisplayService::name($code, $options);
    }
}
