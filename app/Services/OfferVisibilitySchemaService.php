<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferVisibilitySchemaService
{
    public static function ensure(PDO $pdo): void
    {
        try {
            $table = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('offers'));
            if (!$table || !$table->fetchColumn()) { return; }
        } catch (Throwable) { return; }

        $columns = [
            'hidden_at' => "ALTER TABLE offers ADD COLUMN hidden_at DATETIME NULL AFTER updated_at",
            'hidden_by' => "ALTER TABLE offers ADD COLUMN hidden_by INT UNSIGNED NULL AFTER hidden_at",
            'hidden_reason' => "ALTER TABLE offers ADD COLUMN hidden_reason VARCHAR(255) NULL AFTER hidden_by",
            'restored_at' => "ALTER TABLE offers ADD COLUMN restored_at DATETIME NULL AFTER hidden_reason",
            'restored_by' => "ALTER TABLE offers ADD COLUMN restored_by INT UNSIGNED NULL AFTER restored_at",
        ];
        foreach ($columns as $column => $sql) {
            try {
                if (!self::hasColumn($pdo, $column)) { $pdo->exec($sql); }
            } catch (Throwable $e) {
                error_log('Offer visibility schema ensure failed for '.$column.': '.$e->getMessage());
            }
        }
        try {
            $idx = $pdo->query("SHOW INDEX FROM offers WHERE Key_name='idx_offers_hidden_at'");
            if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE offers ADD INDEX idx_offers_hidden_at (hidden_at)'); }
        } catch (Throwable) {}
    }

    public static function ready(PDO $pdo): bool
    {
        try {
            self::ensure($pdo);
            return self::hasColumn($pdo, 'hidden_at') && self::hasColumn($pdo, 'hidden_by') && self::hasColumn($pdo, 'hidden_reason');
        } catch (Throwable) { return false; }
    }

    private static function hasColumn(PDO $pdo, string $column): bool
    {
        try {
            $statement = $pdo->query('SHOW COLUMNS FROM offers LIKE '.$pdo->quote($column));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
