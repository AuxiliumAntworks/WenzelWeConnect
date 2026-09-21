CREATE TABLE tenant_workspace_releases (
    tenant_id INT UNSIGNED PRIMARY KEY,
    is_ready TINYINT(1) NOT NULL DEFAULT 0 CHECK (is_ready IN (0,1)),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
