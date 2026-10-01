-- Existing operative portal records belong exclusively to Wenzel.
-- Existing reminder rules inherit their tender's tenant; no role or mail activation.
ALTER TABLE tender_portals ADD COLUMN IF NOT EXISTS tenant_id BIGINT UNSIGNED NULL;
CREATE INDEX IF NOT EXISTS idx_tender_portal_tenant ON tender_portals(tenant_id,is_active,next_login_due);
UPDATE tender_portals p JOIN app_tenants t ON t.code='wenzel' SET p.tenant_id=t.id WHERE p.tenant_id IS NULL;

CREATE TABLE IF NOT EXISTS tenant_tender_reminder_deliveries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(20) NOT NULL,
    object_id BIGINT UNSIGNED NOT NULL,
    cycle_hash CHAR(64) NOT NULL,
    recipient_user_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    UNIQUE KEY uq_tenant_tender_reminder(tenant_id,kind,object_id,cycle_hash,recipient_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_tender_portal_writes (
    tenant_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    request_key CHAR(32) NOT NULL,
    payload_hash CHAR(64) NOT NULL,
    portal_id BIGINT UNSIGNED NOT NULL,
    operation VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(tenant_id,actor_id,request_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_tender_portal_links (
    tenant_id BIGINT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    portal_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY(tenant_id,tender_id),
    KEY idx_tender_portal_links_portal(tenant_id,portal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
