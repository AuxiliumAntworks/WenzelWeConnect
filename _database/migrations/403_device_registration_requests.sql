-- Additive: pending keys never enter the active WebAuthn credential table.
CREATE TABLE IF NOT EXISTS device_registration_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    device_label VARCHAR(150) NOT NULL,
    credential_hash CHAR(64) NOT NULL,
    credential_id VARBINARY(512) NOT NULL,
    public_key TEXT NOT NULL,
    sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    aaguid CHAR(36) NULL,
    authenticator_attachment VARCHAR(20) NULL,
    transports TEXT NULL,
    user_agent VARCHAR(500) NOT NULL,
    requested_ip VARCHAR(45) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    decided_at DATETIME NULL,
    decided_by INT UNSIGNED NULL,
    credential_record_id INT UNSIGNED NULL,
    UNIQUE KEY uq_device_request_credential (credential_hash),
    KEY idx_device_request_user_time (user_id, created_at),
    KEY idx_device_request_queue (status, expires_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS device_registration_request_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    event_type VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL,
    KEY idx_device_request_event (request_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
