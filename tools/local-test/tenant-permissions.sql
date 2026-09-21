-- Local prototype only. No inferred roles or grants from legacy global roles.
CREATE TABLE tenant_permission_scopes (
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,scope_code),
    CONSTRAINT chk_tenant_scope_enabled CHECK (is_enabled IN (0,1)),
    CONSTRAINT fk_tenant_scope_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_roles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(190) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_tenant_role_identity (tenant_id,id),
    UNIQUE KEY uq_tenant_role_code (tenant_id,code),
    CONSTRAINT fk_tenant_role_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_role_permissions (
    tenant_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    access_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tenant_id,role_id,scope_code),
    CONSTRAINT chk_tenant_role_level CHECK (access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_permission_role FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_permission_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_user_roles (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    role_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,role_id),
    CONSTRAINT fk_tenant_user_role_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_user_role_role FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenant_user_permission_overrides (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    access_level TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,scope_code),
    CONSTRAINT chk_tenant_override_level CHECK (access_level BETWEEN 0 AND 3),
    CONSTRAINT fk_tenant_override_membership FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_override_scope FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
