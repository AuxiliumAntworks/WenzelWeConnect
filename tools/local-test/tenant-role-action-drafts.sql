-- Local review drafts only. Not read by any operative permission resolver.
CREATE TABLE tenant_role_action_drafts (
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 decisions LONGTEXT NOT NULL CHECK (JSON_VALID(decisions)),
 PRIMARY KEY (tenant_id,role_id),
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_role_action_draft_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 role_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 before_decisions LONGTEXT NOT NULL CHECK (JSON_VALID(before_decisions)),
 after_decisions LONGTEXT NOT NULL CHECK (JSON_VALID(after_decisions)),
 occurred_at DATETIME(6) NOT NULL,
 FOREIGN KEY (tenant_id,role_id) REFERENCES tenant_roles(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
