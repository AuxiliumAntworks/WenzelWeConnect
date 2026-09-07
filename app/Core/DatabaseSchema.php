<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use Throwable;

/** Metadata for the supplied connection; also sees columns added during this request. */
final class DatabaseSchema
{
    public static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $stmt = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) { return false; }
    }

    public static function columns(PDO $pdo, string $table): array
    {
        $columns = [];
        try {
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
}
