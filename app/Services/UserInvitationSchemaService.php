<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class UserInvitationSchemaService
{
    public static function ensure(PDO $pdo): void {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_invitation_tokens (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            created_by INT UNSIGNED NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            sent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_user_invitation_tokens_hash (token_hash),
            KEY idx_user_invitation_tokens_user (user_id),
            KEY idx_user_invitation_tokens_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
}
