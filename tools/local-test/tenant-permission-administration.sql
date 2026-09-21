-- Local prototype. Delegations are separate from ordinary write permissions.
CREATE TABLE tenant_permission_administrators (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    max_access_level TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,scope_code),
    CONSTRAINT chk_tenant_admin_max CHECK (max_access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_admin_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_admin_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_permission_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    change_type ENUM('user_override','role_default') NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    before_level TINYINT UNSIGNED NULL,
    after_level TINYINT UNSIGNED NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_tenant_audit (tenant_id,id),
    CONSTRAINT chk_tenant_audit_before CHECK (before_level IS NULL OR before_level BETWEEN 0 AND 3),
    CONSTRAINT chk_tenant_audit_after CHECK (after_level IS NULL OR after_level BETWEEN 0 AND 3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
