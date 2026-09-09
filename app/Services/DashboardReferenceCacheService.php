<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class DashboardReferenceCacheService
{
    public static function ensure(PDO $pdo): void {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `dashboard_fuel_price_cache` (
              `cache_key` varchar(80) NOT NULL,
              `source_url` varchar(500) NOT NULL,
              `fetched_at` datetime DEFAULT NULL,
              `status` varchar(20) NOT NULL DEFAULT 'ok',
              `error_message` text DEFAULT NULL,
              `payload_json` longtext NOT NULL,
              `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`cache_key`),
              KEY `idx_dashboard_fuel_price_fetched_at` (`fetched_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable $e) { error_log('Dashboard cache table ensure failed: '.$e->getMessage()); }
    }
}
