-- Content-free AI request metadata; timestamps are UTC. No foreign keys: retain history after deletion.
CREATE TABLE IF NOT EXISTS ai_request_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    created_at DATETIME NOT NULL,
    user_id INT UNSIGNED NULL,
    tenant_id INT UNSIGNED NULL,
    operation VARCHAR(64) NOT NULL,
    model VARCHAR(120) NULL,
    status VARCHAR(16) NOT NULL,
    error_code BIGINT NULL,
    duration_ms BIGINT UNSIGNED NOT NULL,
    http_status SMALLINT UNSIGNED NULL,
    input_tokens BIGINT UNSIGNED NULL,
    output_tokens BIGINT UNSIGNED NULL,
    total_tokens BIGINT UNSIGNED NULL,
    KEY idx_ai_operation (operation, id),
    KEY idx_ai_status (status, id),
    KEY idx_ai_user (user_id, id),
    KEY idx_ai_tenant (tenant_id, id),
    KEY idx_ai_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
