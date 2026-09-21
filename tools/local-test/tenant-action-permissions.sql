-- Local action foundation only. Draft decisions never populate these tables automatically.
CREATE TABLE tenant_action_policies (
 tenant_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0 CHECK (is_enabled IN (0,1)),
 PRIMARY KEY (tenant_id,scope_code),
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_permission_scopes(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_role_action_permissions (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action_code VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_allowed TINYINT UNSIGNED NOT NULL CHECK (is_allowed IN (0,1)),
 PRIMARY KEY (tenant_id,role_id,scope_code,action_code),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_action_policies(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_user_action_overrides (
 user_id INT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 scope_code VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 action_code VARCHAR(150) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 is_allowed TINYINT UNSIGNED NOT NULL CHECK (is_allowed IN (0,1)),
 PRIMARY KEY (user_id,tenant_id,scope_code,action_code),
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT,
 FOREIGN KEY (tenant_id,scope_code) REFERENCES tenant_action_policies(tenant_id,scope_code) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
