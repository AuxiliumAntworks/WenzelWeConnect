-- v1342: Unternehmensbezogener Zugriffscode für das öffentliche Anfrageformular
CREATE TABLE IF NOT EXISTS customer_request_access_tokens (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    token_cipher TEXT NOT NULL,
    token_prefix VARCHAR(20) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATETIME NULL,
    last_used_at DATETIME NULL,
    use_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_request_access_customer (customer_id),
    UNIQUE KEY uq_customer_request_access_hash (token_hash),
    KEY idx_customer_request_access_active (is_active, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE public_lead_requests
    ADD COLUMN IF NOT EXISTS customer_id INT UNSIGNED NULL AFTER lead_id,
    ADD COLUMN IF NOT EXISTS customer_contact_id INT UNSIGNED NULL AFTER customer_id;

CREATE INDEX IF NOT EXISTS idx_public_lead_requests_customer ON public_lead_requests (customer_id);
CREATE INDEX IF NOT EXISTS idx_public_lead_requests_contact ON public_lead_requests (customer_contact_id);
