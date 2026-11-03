-- Protokoll der Übernahme der Bestandswerte Kundendaten (Paket B-II-a, Entscheidung B9). Erweitert nur die erlaubten Werte; wiederholbar.
SET @wc_area_adopt_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE tenant_area_release_audit DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_action;
ALTER TABLE tenant_area_release_audit
    ADD CONSTRAINT chk_tenant_area_audit_action CHECK (action IN ('release','block','migration','setup','adopt'));
SET SESSION lock_wait_timeout=@wc_area_adopt_lock_wait;
