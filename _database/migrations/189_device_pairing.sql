ALTER TABLE users ADD COLUMN device_pairing_required TINYINT(1) NOT NULL DEFAULT 0 AFTER force_two_factor_setup;

CREATE TABLE IF NOT EXISTS device_pairing_invites (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE user_webauthn_credentials
    ADD COLUMN aaguid CHAR(36) NULL AFTER device_type,
    ADD COLUMN authenticator_attachment VARCHAR(20) NULL AFTER aaguid,
    ADD COLUMN user_agent TEXT NULL AFTER transports,
    ADD COLUMN registered_ip VARCHAR(45) NULL AFTER user_agent;
