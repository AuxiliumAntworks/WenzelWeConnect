<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/** Metadata for the supplied connection; also sees columns added during this request. */
final class DatabaseSchema
{
    private static ?\WeakMap $columnCache = null;
    private static ?\WeakMap $tableCache = null;

    public static function cachedColumns(PDO $pdo, string $table, bool $refresh = false): array
    {
        self::$columnCache ??= new \WeakMap();
        $cache = self::$columnCache[$pdo] ?? [];
        if (self::isSqlite($pdo)) {
            $version = (int)$pdo->query('PRAGMA schema_version')->fetchColumn();
            if (($cache[':schema-version'] ?? null) !== $version) { $cache = [':schema-version'=>$version]; }
        }
        if ($refresh || !array_key_exists($table, $cache)) { $cache[$table] = self::columns($pdo, $table); }
        self::$columnCache[$pdo] = $cache;
        return $cache[$table];
    }

    public static function cachedTableExists(PDO $pdo, string $table): bool
    {
        self::$tableCache ??= new \WeakMap();
        $cache = self::$tableCache[$pdo] ?? [];
        if (self::isSqlite($pdo)) {
            $version = (int)$pdo->query('PRAGMA schema_version')->fetchColumn();
            if (($cache[':schema-version'] ?? null) !== $version) { $cache = [':schema-version'=>$version]; }
        }
        if (empty($cache[$table])) { $cache[$table] = self::tableExists($pdo, $table); }
        self::$tableCache[$pdo] = $cache;
        return $cache[$table];
    }

    public static function cachedHasColumn(PDO $pdo, string $table, string $column): bool
    {
        return isset(self::cachedColumns($pdo, $table)[$column]);
    }
    public static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            if (self::isSqlite($pdo)) {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:name");
                $stmt->execute([':name'=>$table]);
                return (bool)$stmt->fetchColumn();
            }
            $stmt = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) { return false; }
    }

    public static function columns(PDO $pdo, string $table): array
    {
        $columns = [];
        try {
            if (self::isSqlite($pdo)) {
                foreach ($pdo->query('PRAGMA table_info('.$pdo->quote($table).')')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $columns[(string)$row['name']] = true;
                }
                return $columns;
            }
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`', '``', $table).'`');
            foreach ($stmt ? $stmt->fetchAll() : [] as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $columns[$name] = true; }
            }
        } catch (Throwable) {}
        return $columns;
    }

    public static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        return isset(self::columns($pdo, $table)[$column]);
    }

    private static function isSqlite(PDO $pdo): bool
    {
        try { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'; }
        catch (Throwable) { return false; }
    }
}
