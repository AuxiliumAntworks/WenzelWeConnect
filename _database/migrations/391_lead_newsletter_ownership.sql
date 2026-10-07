-- Additive bindings for the explicitly included lead presentation workflow.
-- Existing unbound presentations retain their historical Wenzel origin.
CREATE TABLE IF NOT EXISTS tenant_lead_newsletter_campaigns (
    campaign_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    queued_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead_newsletter_tenant(tenant_id,campaign_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS tenant_lead_newsletter_templates (
    template_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_lead_newsletter_template_tenant(tenant_id,template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
