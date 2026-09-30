-- Additive tenant-owned Microsoft Graph credentials. No global credentials or tokens are copied.
CREATE TABLE tenant_mail_m365_connections (
    tenant_id INT UNSIGNED PRIMARY KEY,
    client_secret_encrypted TEXT NULL,
    access_token_encrypted MEDIUMTEXT NULL,
    refresh_token_encrypted MEDIUMTEXT NULL,
    token_expires_at BIGINT UNSIGNED NULL,
    connected_email VARCHAR(190) NULL,
    granted_scopes VARCHAR(1000) NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    connected_at DATETIME(6) NULL,
    updated_at DATETIME(6) NULL,
    FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
