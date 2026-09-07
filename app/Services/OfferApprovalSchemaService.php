<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferApprovalSchemaService
{
    public static function ensureStatuses(PDO $pdo): void {
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offers')) { return; }
            $columnStmt = $pdo->query("SHOW COLUMNS FROM offers LIKE 'status'");
            $column = $columnStmt ? $columnStmt->fetch() : null;
            $type = strtolower(trim((string)($column['Type'] ?? '')));
            if ($type !== '' && str_starts_with($type, 'enum(') && (!str_contains($type, "'approval_pending'") || !str_contains($type, "'approved'"))) {
                preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string)($column['Type'] ?? ''), $matches);
                $values = [];
                foreach (($matches[1] ?? []) as $rawValue) {
                    $value = stripcslashes((string)$rawValue);
                    if ($value !== '' && !in_array($value, $values, true)) { $values[] = $value; }
                }
                $sentIndex = array_search('sent', $values, true);
                $insertIndex = $sentIndex === false ? count($values) : (int)$sentIndex;
                foreach (['approval_pending', 'approved'] as $approvalStatus) {
                    if (!in_array($approvalStatus, $values, true)) {
                        array_splice($values, $insertIndex, 0, [$approvalStatus]);
                        $insertIndex++;
                    }
                }
                if ($values) {
                    $enumSql = implode(',', array_map(static fn(string $value): string => "'".str_replace(["\\", "'"], ["\\\\", "\\'"], $value)."'", $values));
                    $nullSql = strtoupper((string)($column['Null'] ?? 'NO')) === 'YES' ? ' NULL' : ' NOT NULL';
                    $default = $column['Default'] ?? null;
                    $defaultSql = $default === null ? '' : ' DEFAULT '.$pdo->quote((string)$default);
                    $pdo->exec('ALTER TABLE offers MODIFY COLUMN status ENUM('.$enumSql.')'.$nullSql.$defaultSql);
                }
            }

            if (DatabaseSchema::tableExists($pdo, 'offer_statuses')) {
                $pdo->exec("INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at)
                VALUES ('approval_pending','Warte auf Freigabe',25,1,0,0,0,NOW(),NOW())
                ON DUPLICATE KEY UPDATE label=VALUES(label), sort_order=VALUES(sort_order), is_active=1, is_final=0, reminder_customer_enabled=0, reminder_sales_enabled=0, updated_at=NOW()");
                $pdo->exec("INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at)
                VALUES ('approved','Freigegeben',28,1,0,0,0,NOW(),NOW())
                ON DUPLICATE KEY UPDATE label=VALUES(label), sort_order=VALUES(sort_order), is_active=1, is_final=0, reminder_customer_enabled=0, reminder_sales_enabled=0, updated_at=NOW()");
            }
        } catch (Throwable $e) {
            error_log('Offer waiting approval status schema ensure failed: '.$e->getMessage());
        }
    }

    public static function ensure(PDO $pdo): void {
        \App\Services\OfferApprovalSchemaService::ensureStatuses($pdo);
        \App\Services\OfferRejectionSchemaService::ensure($pdo);
        try {
            if (!DatabaseSchema::tableExists($pdo, 'offers')) { return; }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_status')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_status VARCHAR(40) NOT NULL DEFAULT 'not_requested' AFTER status"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_mode')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_mode ENUM('all','any') NOT NULL DEFAULT 'all' AFTER approval_status"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_responsible_contact_id')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_responsible_contact_id INT UNSIGNED NULL AFTER approval_status"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_requested_by')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_requested_by INT UNSIGNED NULL AFTER approval_responsible_contact_id"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_requested_at')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_requested_at DATETIME NULL AFTER approval_requested_by"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_decided_by')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_decided_by INT UNSIGNED NULL AFTER approval_requested_at"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_decided_at')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_decided_at DATETIME NULL AFTER approval_decided_by"); }
            if (!DatabaseSchema::hasColumn($pdo, 'offers','approval_note')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_note TEXT NULL AFTER approval_decided_at"); }
            if (!DatabaseSchema::tableExists($pdo, 'offer_approval_log')) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS offer_approval_log (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id INT UNSIGNED NOT NULL,
                action VARCHAR(60) NOT NULL,
                responsible_contact_id INT UNSIGNED NULL,
                user_id INT UNSIGNED NULL,
                note TEXT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_offer_approval_log_offer (offer_id),
                INDEX idx_offer_approval_log_action (action)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            if (!DatabaseSchema::tableExists($pdo, 'offer_approvals')) {
                $pdo->exec("CREATE TABLE IF NOT EXISTS offer_approvals (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id INT UNSIGNED NOT NULL,
                approver_contact_id INT UNSIGNED NOT NULL,
                status ENUM('pending','approved','rejected','not_required') NOT NULL DEFAULT 'pending',
                decided_by_user_id INT UNSIGNED NULL,
                comment TEXT NULL,
                decided_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_offer_approver (offer_id, approver_contact_id),
                KEY idx_offer_approvals_contact (approver_contact_id, status),
                KEY idx_offer_approvals_offer (offer_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            if (DatabaseSchema::tableExists($pdo, 'offer_approvals')) {
                $pdo->exec("INSERT IGNORE INTO offer_approvals
                (offer_id,approver_contact_id,status,decided_by_user_id,comment,decided_at,created_at,updated_at)
                SELECT id,approval_responsible_contact_id,
                    CASE approval_status WHEN 'approved' THEN 'approved' WHEN 'rejected' THEN 'rejected' ELSE 'pending' END,
                    approval_decided_by,approval_note,approval_decided_at,
                    COALESCE(approval_requested_at,created_at,NOW()),
                    COALESCE(approval_decided_at,approval_requested_at,updated_at,NOW())
                FROM offers
                WHERE approval_responsible_contact_id IS NOT NULL
                  AND approval_responsible_contact_id>0
                  AND approval_status IN ('requested','approved','rejected')");
            }
        } catch (Throwable $e) {}
    }
}
