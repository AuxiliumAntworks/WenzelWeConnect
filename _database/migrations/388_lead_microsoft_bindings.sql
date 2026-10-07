-- Additive configuration only. No automatic assignment, import, export or calendar creation.
CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_sources (
    source_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_bindings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    binding_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    connection_id BIGINT UNSIGNED NOT NULL,
    provider_tenant_id VARCHAR(100) NOT NULL,
    provider_user_id VARCHAR(190) NOT NULL,
    source_kind VARCHAR(20) NOT NULL,
    source_id VARCHAR(1024) NOT NULL,
    source_name VARCHAR(255) NOT NULL,
    source_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    mailbox_id BIGINT UNSIGNED NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY uq_lead_microsoft_binding (binding_hash),
    KEY idx_lead_microsoft_binding_user (user_id,tenant_id,source_kind,is_enabled)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_defaults (
    user_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    source_kind VARCHAR(20) NOT NULL,
    binding_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id,tenant_id,source_kind)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tenant_lead_microsoft_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_values LONGTEXT NOT NULL,
    after_values LONGTEXT NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
) ENGINE=InnoDB;
