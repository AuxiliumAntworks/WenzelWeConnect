-- Protokoll der Grundausstattung je Mandant (Paket B, Entscheidung B6). Erweitert nur die erlaubten Werte; wiederholbar.
SET @wc_area_setup_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE tenant_area_release_audit DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_area;
ALTER TABLE tenant_area_release_audit DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_action;
ALTER TABLE tenant_area_release_audit
    ADD CONSTRAINT chk_tenant_area_audit_area CHECK (area IN ('workspace','customers','offers','tenders','setup')),
    ADD CONSTRAINT chk_tenant_area_audit_action CHECK (action IN ('release','block','migration','setup'));
SET SESSION lock_wait_timeout=@wc_area_setup_lock_wait;
