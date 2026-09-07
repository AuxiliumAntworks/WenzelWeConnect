<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class UserSignatureSchemaService
{
    public static function ensureUserMail(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'users')) { return; }
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'users', 'reply_to_email')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN reply_to_email VARCHAR(190) NULL AFTER email");
            }
        } catch (Throwable) {}
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'users', 'send_as_email')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN send_as_email VARCHAR(190) NULL AFTER reply_to_email");
            }
        } catch (Throwable) {}
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'users', 'send_as_name')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN send_as_name VARCHAR(190) NULL AFTER send_as_email");
            }
        } catch (Throwable) {}
    }

    public static function ensure(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'users')) { return; }
        try {
            if (!DatabaseSchema::hasColumn($pdo, 'users', 'signature_text')) {
                $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name");
            }
        } catch (Throwable) {}
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS user_signature_values (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            field_key VARCHAR(80) NOT NULL,
            value_text TEXT NULL,
            pending_ad_value TEXT NULL,
            ad_status VARCHAR(40) NOT NULL DEFAULT 'local',
            ad_error_text TEXT NULL,
            updated_by INT NULL,
            updated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_user_signature_field (user_id, field_key),
            KEY idx_user_signature_status (ad_status),
            KEY idx_user_signature_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable) {}
        try {
            if (DatabaseSchema::tableExists($pdo, 'user_signature_values') && !DatabaseSchema::hasColumn($pdo, 'user_signature_values', 'ad_error_text')) {
                $pdo->exec("ALTER TABLE user_signature_values ADD COLUMN ad_error_text TEXT NULL AFTER ad_status");
            }
        } catch (Throwable) {}
    }
}
