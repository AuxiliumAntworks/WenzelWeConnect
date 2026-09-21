-- Local offer object scopes. Missing scope always denies object access.
CREATE TABLE tenant_role_offer_scopes (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 scope_mode ENUM('own','all_read','all_write') NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY (tenant_id,role_id),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_assignments (
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,offer_id,user_id),
 FOREIGN KEY (tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_scope_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_mode VARCHAR(20) NOT NULL,
 after_mode VARCHAR(20) NOT NULL,
 revision INT UNSIGNED NOT NULL,
 occurred_at DATETIME(6) NOT NULL,
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Immutable origin in the pilot; do not infer historic creators from editable owner fields.
CREATE TABLE tenant_offer_creators (
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (tenant_id,offer_id),
 FOREIGN KEY (tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (user_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
