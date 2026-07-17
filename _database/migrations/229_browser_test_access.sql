-- Einmaliger, kurzlebiger und IP-gebundener Browser-Testzugang für
-- eingebettete Entwicklungsbrowser ohne WebAuthn-Unterstützung.

CREATE TABLE IF NOT EXISTS browser_test_access_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token_hash CHAR(64) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    bound_ip VARCHAR(45) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    used_ip VARCHAR(45) NULL,
    used_user_agent TEXT NULL,
    revoked_at DATETIME NULL,
    revoked_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_browser_test_access_token_hash (token_hash),
    KEY idx_browser_test_access_user (user_id, expires_at),
    KEY idx_browser_test_access_creator (created_by, created_at),
    KEY idx_browser_test_access_expiry (expires_at, used_at, revoked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
