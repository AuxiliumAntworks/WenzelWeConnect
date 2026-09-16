<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth
    {
        public static bool $loggedIn = true;
        public static bool $manage = true;
        public static function requireLogin(): void { if (!self::$loggedIn) { throw new \RuntimeException('login-required'); } }
        public static function can(string $permission): bool { return self::$loggedIn && self::$manage && $permission === 'transport.manage'; }
        public static function requirePermission(string $permission): void { if (!self::can($permission)) { throw new \RuntimeException('permission-required'); } }
    }
}
namespace App\Core {
    final class Database
    { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } }
        public static \PDO $connection;
        public static function pdo(): \PDO { return self::$connection; }
    }
}
namespace {
    require_once dirname(__DIR__,2).'/app/bootstrap.php';
    function csrf_check(): void { if (($_POST['_csrf'] ?? null) !== ($_SESSION['_csrf'] ?? 'missing')) { throw new \RuntimeException('csrf-rejected'); } }
    function page_start(string $title, string $subtitle = ''): void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).'</title><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"></head><body><main class="uk-container uk-container-large uk-padding"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
    }
    function page_end(): void { echo '</main></body></html>'; }
    function trailer_test_schema(\PDO $pdo): void {
        $sql=explode(';',(string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/308_transport_vehicles.sql'))[0];
        $sql=str_replace('INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY AUTOINCREMENT',$sql);
        $sql=preg_replace('/,\s*KEY idx_transport_vehicles_active \(is_active,name\)/','',$sql);
        $sql=preg_replace('/\) ENGINE=.*$/s',')',$sql);
        $pdo->exec($sql);
        foreach (['body_code TEXT', 'body_certificate TEXT', 'load_plan_ref TEXT', 'load_limits TEXT'] as $column) {
            $existing=$pdo->query('PRAGMA table_info(transport_vehicles)')->fetchAll(PDO::FETCH_ASSOC);
            if (!in_array(explode(' ', $column)[0],array_column($existing,'name'),true)) { $pdo->exec('ALTER TABLE transport_vehicles ADD COLUMN '.$column); }
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS freight_pallet_types (id INTEGER PRIMARY KEY,name TEXT,length_cm REAL,width_cm REAL,is_active INTEGER,sort_order INTEGER)');
    }
}
