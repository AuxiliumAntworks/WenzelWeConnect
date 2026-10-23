<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/**
 * Metadata for the supplied connection; also sees columns added during this request.
 *
 * hasColumn(), columns() and tableExists() reuse their result within one request only
 * for AuditedPDO connections. AuditedPDO runs every ALTER/CREATE/DROP/RENAME through
 * forget(), so DDL executed during the request is visible to the next check. Other PDO
 * connections cannot report their DDL and keep querying the database every time.
 */
final class DatabaseSchema
{
    private static ?\WeakMap $columnCache = null;
    private static ?\WeakMap $tableCache = null;
    private static ?\WeakMap $requestColumnCache = null;
    private static ?\WeakMap $requestTableCache = null;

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
        if (!$pdo instanceof AuditedPDO) { return self::readTableExists($pdo, $table) ?? false; }
        self::$requestTableCache ??= new \WeakMap();
        $cache = self::$requestTableCache[$pdo] ?? [];
        if (array_key_exists($table, $cache)) { return $cache[$table]; }
        $exists = self::readTableExists($pdo, $table);
        if ($exists === null) { return false; }
        $cache[$table] = $exists;
        self::$requestTableCache[$pdo] = $cache;
        return $exists;
    }

    public static function columns(PDO $pdo, string $table): array
    {
        if (!$pdo instanceof AuditedPDO) { return self::readColumns($pdo, $table) ?? []; }
        self::$requestColumnCache ??= new \WeakMap();
        $cache = self::$requestColumnCache[$pdo] ?? [];
        if (array_key_exists($table, $cache)) { return $cache[$table]; }
        $columns = self::readColumns($pdo, $table);
        if ($columns === null) { return []; }
        $cache[$table] = $columns;
        self::$requestColumnCache[$pdo] = $cache;
        return $columns;
    }

    public static function hasColumn(PDO $pdo, string $table, string $column): bool
    {
        return isset(self::columns($pdo, $table)[$column]);
    }

    /** Drops cached table/column results of this connection: one table, or all after unknown DDL. */
    public static function forget(PDO $pdo, ?string $table = null): void
    {
        foreach ([self::$columnCache, self::$tableCache, self::$requestColumnCache, self::$requestTableCache] as $cache) {
            if ($cache === null || !isset($cache[$pdo])) { continue; }
            if ($table === null) { unset($cache[$pdo]); continue; }
            $entries = $cache[$pdo];
            unset($entries[$table]);
            $cache[$pdo] = $entries;
        }
    }

    /** True if the statement may change tables or columns. False positives only cost a cache refresh. */
    public static function changesSchema(string $sql): bool
    {
        return preg_match('/\b(?:ALTER|CREATE|DROP|RENAME)\b/i', $sql) === 1;
    }

    /**
     * Invalidates after DDL. A single CREATE/ALTER/DROP TABLE on one unqualified table only
     * affects that table; everything else (RENAME, several tables or statements, views,
     * qualified names) drops the whole connection cache.
     */
    public static function forgetAfter(PDO $pdo, string $sql): void
    {
        $table = null;
        if (preg_match_all('/\b(?:ALTER|CREATE|DROP|RENAME)\b/i', $sql) === 1
            && preg_match('/^\s*(?:CREATE\s+(?:TEMPORARY\s+)?TABLE(?:\s+IF\s+NOT\s+EXISTS)?|ALTER\s+TABLE|DROP\s+(?:TEMPORARY\s+)?TABLE(?:\s+IF\s+EXISTS)?)\s+(?!(?:IF|NOT|EXISTS|LIKE|AS)\b)`?([A-Za-z0-9_]+)`?(?=[\s(;]|$)(?!\s*,)/i', $sql, $match)
            && !preg_match('/;\s*\S/', $sql)) {
            $table = $match[1];
        }
        self::forget($pdo, $table);
    }

    /** @return bool|null null if the lookup failed; failures are never cached */
    private static function readTableExists(PDO $pdo, string $table): ?bool
    {
        try {
            if (self::isSqlite($pdo)) {
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=:name");
                $stmt->execute([':name'=>$table]);
                return (bool)$stmt->fetchColumn();
            }
            $stmt = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return $stmt ? (bool)$stmt->fetchColumn() : null;
        } catch (Throwable) { return null; }
    }

    /** @return array<string,true>|null null if the lookup failed; failures are never cached */
    private static function readColumns(PDO $pdo, string $table): ?array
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
            if (!$stmt) { return null; }
            foreach ($stmt->fetchAll() as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $columns[$name] = true; }
            }
        } catch (Throwable) { return null; }
        return $columns;
    }

    private static function isSqlite(PDO $pdo): bool
    {
        try { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'; }
        catch (Throwable) { return false; }
    }
}
