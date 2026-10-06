-- Additive preparation only. Does not grant permissions or change campaigns/queues.
CREATE TABLE IF NOT EXISTS tenant_newsletter_policies (
    tenant_id INT UNSIGNED NOT NULL,
    allowed_types_json LONGTEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_newsletter_policy_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT chk_newsletter_policy_types CHECK (JSON_VALID(allowed_types_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_newsletter_policy_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    before_types_json LONGTEXT NOT NULL,
    after_types_json LONGTEXT NOT NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_newsletter_policy_audit (tenant_id,id),
    CONSTRAINT fk_newsletter_policy_audit_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_newsletter_policy_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT chk_newsletter_policy_audit_before CHECK (JSON_VALID(before_types_json)),
    CONSTRAINT chk_newsletter_policy_audit_after CHECK (JSON_VALID(after_types_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_newsletter_binding (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 legacy_tenant_id INT UNSIGNED NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 0,
 CONSTRAINT fk_newsletter_binding_tenant FOREIGN KEY(legacy_tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 CONSTRAINT chk_newsletter_binding_singleton CHECK(id=1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_newsletter_settings (
 tenant_id INT UNSIGNED NOT NULL,
 setting_key VARCHAR(100) NOT NULL,
 setting_value LONGTEXT NOT NULL,
 PRIMARY KEY(tenant_id,setting_key),
 CONSTRAINT fk_newsletter_setting_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS tenant_newsletter_suppressions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 email VARCHAR(320) NOT NULL,
 reason VARCHAR(40) NOT NULL,
 source_campaign_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_tenant_suppression(tenant_id,email),
 CONSTRAINT fk_newsletter_suppression_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing preparation DDL, now part of the numbered migration.
-- No binding, policy grants, activation or historical-data rewrite.
ALTER TABLE tenant_newsletter_binding ADD COLUMN IF NOT EXISTS activated_by INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS activated_at DATETIME NULL;
ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_campaign_templates ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_recipient_lists ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_images ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_global_attachments ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_attachment_categories ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ADD INDEX IF NOT EXISTS idx_newsletter_tenant (tenant_id,id);
ALTER TABLE newsletter_campaigns ADD COLUMN IF NOT EXISTS dispatch_kind VARCHAR(32) NULL, ADD COLUMN IF NOT EXISTS dispatch_actor_id INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS dispatch_restricted_view TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS dispatch_view_role_id INT UNSIGNED NULL;
ALTER TABLE newsletter_campaign_templates ADD COLUMN IF NOT EXISTS tenant_owner INT UNSIGNED GENERATED ALWAYS AS (COALESCE(tenant_id,0)) VIRTUAL, ADD UNIQUE INDEX IF NOT EXISTS uq_tenant_name (tenant_owner,name);
ALTER TABLE newsletter_campaign_templates DROP INDEX IF EXISTS uq_newsletter_campaign_template_name;
ALTER TABLE newsletter_attachment_categories ADD COLUMN IF NOT EXISTS tenant_owner INT UNSIGNED GENERATED ALWAYS AS (COALESCE(tenant_id,0)) VIRTUAL, ADD UNIQUE INDEX IF NOT EXISTS uq_tenant_name (tenant_owner,name);
ALTER TABLE newsletter_attachment_categories DROP INDEX IF EXISTS uq_newsletter_attachment_category_name;
