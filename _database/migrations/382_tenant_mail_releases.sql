-- Additive opt-in release for mail without enabling a tenant workspace or domain.
-- Existing active tenants keep their existing operational gate. No automatic release.
CREATE TABLE IF NOT EXISTS tenant_mail_releases (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (is_enabled IN (0,1)),
    admin_tenant_id INT UNSIGNED NOT NULL,
    callback_domain VARCHAR(253) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NOT NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (admin_tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
