-- Additive preparation only. No existing mailbox is granted automatically.
-- No mailbox FK: disconnecting/deleting a Microsoft account must remain possible.
CREATE TABLE IF NOT EXISTS tenant_m365_sender_grants (
    tenant_id INT UNSIGNED NOT NULL,
    mailbox_id BIGINT UNSIGNED NOT NULL,
    identity_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_allowed TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (is_allowed IN (0,1)),
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NOT NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (tenant_id,mailbox_id),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
