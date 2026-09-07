<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferEditSchemaService
{
    public static function ensure(PDO $pdo): void {
        try {
            $table = $pdo->query('SHOW TABLES LIKE '.$pdo->quote('offers'));
            if (!$table || !$table->fetchColumn()) { return; }
            if (!self::hasColumn($pdo, 'sent_edit_unlocked_at')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN sent_edit_unlocked_at DATETIME NULL AFTER updated_at');
            }
            if (!self::hasColumn($pdo, 'sent_edit_unlocked_by')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN sent_edit_unlocked_by INT NULL AFTER sent_edit_unlocked_at');
            }
        } catch (Throwable $e) {
            error_log('sent edit schema ensure failed: '.$e->getMessage());
        }
    }

    public static function hasColumn(PDO $pdo, string $column): bool
    {
        try {
            $statement = $pdo->query('SHOW COLUMNS FROM offers LIKE '.$pdo->quote($column));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
