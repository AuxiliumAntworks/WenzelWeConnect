<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class CountryRegionService
{
    public static function validId(PDO $pdo, int $regionId, string $countryCode): ?int {
        if ($regionId <= 0 || !DatabaseSchema::tableExists($pdo, 'freight_country_regions')) { return null; }
        $stmt = $pdo->prepare('SELECT id FROM freight_country_regions WHERE id=:id AND country_code=:country AND is_active=1 LIMIT 1');
        $stmt->execute([':id'=>$regionId, ':country'=>strtoupper(substr(trim($countryCode),0,2))]);
        $id = (int)($stmt->fetchColumn() ?: 0);
        return $id > 0 ? $id : null;
    }

    public static function name(PDO $pdo, int $regionId): string {
        static $caches;
        $caches ??= new \WeakMap();
        $cache = $caches[$pdo] ?? [];
        if ($regionId <= 0) { return ''; }
        if (array_key_exists($regionId, $cache)) { return $cache[$regionId]; }
        if (!DatabaseSchema::tableExists($pdo, 'freight_country_regions')) { return ($caches[$pdo] = array_replace($cache, [$regionId=>'']))[$regionId]; }
        try {
            $stmt=$pdo->prepare('SELECT name FROM freight_country_regions WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$regionId]);
            return ($caches[$pdo] = array_replace($cache, [$regionId=>(string)($stmt->fetchColumn() ?: '')]))[$regionId];
        } catch (Throwable) { return ($caches[$pdo] = array_replace($cache, [$regionId=>'']))[$regionId]; }
    }
    public static function options(PDO $pdo): array
    {
        $rows = [];
        if (DatabaseSchema::tableExists($pdo, 'freight_country_regions')) {
            try {
                $rows = $pdo->query('SELECT id,country_code,region_code,name FROM freight_country_regions WHERE is_active=1 ORDER BY country_code,sort_order,name')->fetchAll() ?: [];
            } catch (Throwable) { $rows = []; }
        }
        return $rows;
    }
}
