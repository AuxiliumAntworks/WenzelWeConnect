<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class DevicePairingSchemaService
{
    public static function ensure(PDO $pdo): void {
        if (!DatabaseSchema::hasColumn($pdo, 'users', 'device_pairing_required')) {
            try { $pdo->exec('ALTER TABLE users ADD COLUMN device_pairing_required TINYINT(1) NOT NULL DEFAULT 0 AFTER force_two_factor_setup'); } catch (Throwable) {}
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS device_pairing_invites (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            device_label VARCHAR(150) NULL,
            created_by INT UNSIGNED NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            revoked_at DATETIME NULL,
            revoked_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_device_pairing_invites_hash (token_hash),
            KEY idx_device_pairing_invites_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $extraColumns = [
            'aaguid' => "ALTER TABLE user_webauthn_credentials ADD COLUMN aaguid CHAR(36) NULL AFTER device_type",
            'authenticator_attachment' => "ALTER TABLE user_webauthn_credentials ADD COLUMN authenticator_attachment VARCHAR(20) NULL AFTER aaguid",
            'user_agent' => "ALTER TABLE user_webauthn_credentials ADD COLUMN user_agent TEXT NULL AFTER transports",
            'registered_ip' => "ALTER TABLE user_webauthn_credentials ADD COLUMN registered_ip VARCHAR(45) NULL AFTER user_agent",
        ];
        foreach ($extraColumns as $column => $ddl) {
            if (!DatabaseSchema::hasColumn($pdo, 'user_webauthn_credentials', $column)) {
                try { $pdo->exec($ddl); } catch (Throwable) {}
            }
        }
    }
}
