CREATE TABLE tenant_design_profiles (
    scope_id INT UNSIGNED PRIMARY KEY,
    tenant_id INT UNSIGNED NULL UNIQUE,
    values_json JSON NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    CHECK (scope_id = COALESCE(tenant_id,0)),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE tenant_design_permissions (
    user_id INT UNSIGNED NOT NULL,
    scope_id INT UNSIGNED NOT NULL,
    can_write TINYINT(1) NOT NULL DEFAULT 0 CHECK (can_write IN (0,1)),
    PRIMARY KEY (user_id,scope_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (scope_id) REFERENCES tenant_design_profiles(scope_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE tenant_design_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values JSON NULL,
    after_values JSON NOT NULL,
    reason VARCHAR(190) NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    INDEX(scope_id,id),
    FOREIGN KEY (scope_id) REFERENCES tenant_design_profiles(scope_id) ON DELETE RESTRICT,
    FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
CREATE TABLE tenant_design_legacy_snapshot (
    id INT UNSIGNED PRIMARY KEY,
    design_values JSON NOT NULL,
    pdf_values JSON NOT NULL,
    captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
