-- A login preference only. Existing memberships and roles remain authoritative.
CREATE TABLE IF NOT EXISTS user_tenant_preferences (
    user_id INT UNSIGNED NOT NULL,
    primary_tenant_id INT UNSIGNED NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (user_id),
    KEY idx_user_primary_tenant (primary_tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_user_assignment_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values LONGTEXT NOT NULL,
    after_values LONGTEXT NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_user_assignment_audit (user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
