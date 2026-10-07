-- Additive preparation only. Does not activate tenant reads/writes or reassign records.
-- Backfill runs separately in bounded, restartable transactions after writer coverage.
SET SESSION lock_wait_timeout=5;
ALTER TABLE leads ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL, ALGORITHM=INSTANT;
ALTER TABLE leads ADD INDEX IF NOT EXISTS idx_leads_tenant_id(tenant_id,id), ALGORITHM=INPLACE, LOCK=NONE;
CREATE TABLE IF NOT EXISTS tenant_lead_ownership_audit (
    lead_id BIGINT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    origin VARCHAR(40) NOT NULL,
    assigned_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY(lead_id),
    KEY idx_lead_ownership_tenant(tenant_id,lead_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
