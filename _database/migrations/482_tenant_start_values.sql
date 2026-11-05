-- Startwerte neuer Mandanten aus dem Bestandsmandanten (Paket Startwerte, Entscheidungen C13/C14, S1–S8).
-- Additiv und wiederholbar: Zuordnung kopierter Vorlagen (Quelle → Kopie je Mandant) und erweiterte Protokollwerte.
SET @wc_start_values_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS tenant_start_value_copies (
    tenant_id INT UNSIGNED NOT NULL,
    kind VARCHAR(32) NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (tenant_id,kind,source_id),
    UNIQUE KEY uniq_start_value_target (kind,target_id),
    CONSTRAINT chk_start_value_kind CHECK (kind IN ('template','text_template')),
    FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenant_area_release_audit DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_area;
ALTER TABLE tenant_area_release_audit DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_action;
ALTER TABLE tenant_area_release_audit
    ADD CONSTRAINT chk_tenant_area_audit_area CHECK (area IN ('workspace','customers','offers','tenders','setup','startvalues')),
    ADD CONSTRAINT chk_tenant_area_audit_action CHECK (action IN ('release','block','migration','setup','adopt','start'));

SET SESSION lock_wait_timeout=@wc_start_values_lock_wait;
