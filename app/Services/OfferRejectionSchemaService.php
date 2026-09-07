<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferRejectionSchemaService
{
    private static ?\WeakMap $attempted = null;

    public static function ensure(PDO $pdo): void {
        self::$attempted ??= new \WeakMap();
        if (isset(self::$attempted[$pdo])) { return; }
        self::$attempted[$pdo] = true;
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS offer_rejection_reasons (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                label VARCHAR(190) NOT NULL,
                sort_order INT NOT NULL DEFAULT 100,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                KEY idx_offer_rejection_reasons_active_sort (is_active, sort_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            if (!self::hasColumn($pdo, 'rejection_reason_id')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_reason_id INT UNSIGNED NULL AFTER status');
            }
            if (!self::hasColumn($pdo, 'rejection_reason_label')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_reason_label VARCHAR(190) NULL AFTER rejection_reason_id');
            }
            if (!self::hasColumn($pdo, 'rejection_note')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_note TEXT NULL AFTER rejection_reason_label');
            }
            if (!self::hasColumn($pdo, 'rejected_at')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN rejected_at DATETIME NULL AFTER rejection_note');
            }
            if (!self::hasColumn($pdo, 'rejected_by')) {
                $pdo->exec('ALTER TABLE offers ADD COLUMN rejected_by INT NULL AFTER rejected_at');
            }
            $count=(int)$pdo->query('SELECT COUNT(*) FROM offer_rejection_reasons')->fetchColumn();
            if ($count === 0) {
                $seed=$pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,:sort,1,NOW(),NOW())');
                foreach ([['Zu teuer',10],['Zu spät abgegeben',20],['Keine Rückmeldung des Kunden',30]] as $row) {
                    $seed->execute([':label'=>$row[0],':sort'=>$row[1]]);
                }
            }
        } catch (Throwable $e) {
            error_log('offer rejection schema ensure failed: '.$e->getMessage());
        }
    }

    private static function hasColumn(PDO $pdo, string $column): bool
    {
        try {
            $statement = $pdo->query('SHOW COLUMNS FROM offers LIKE '.$pdo->quote($column));
            return $statement && (bool)$statement->fetchColumn();
        } catch (Throwable) { return false; }
    }
}
