-- Migration 547: Fachbereich „Leads“ in den Mandantenfreigaben zulassen
-- Nutzerauftrag 25.11.2026 (_manual/leads-globalmind-aktivierungspruefung.md): Leads für weitere Mandanten (Global Mind)
-- freischalten. Befund: weitere Mandanten erreichen nur freigegebene Fachbereiche (TenantAreaBoundary); „Leads“ war kein
-- Fachbereich, daher für Global Mind/WeCombi gesperrt und nicht im Menü.
-- Nutzerentscheidung 25.11.2026: „Leads“ als eigener Fachbereich (Freischaltung je Mandant durch aktiven globalen
-- Sysadmin unter Einstellungen → Mandantenfreigaben, Voraussetzung Kundendaten, Notschalter TENANT_LEAD_WORKFLOWS).
-- Zweck: CHECK-Bedingungen von tenant_area_releases/tenant_area_release_audit um den Bereich 'leads' erweitern
-- (bisherige Werte bleiben zulässig; die Neuanlage prüft die vorhandenen Zeilen).
-- Auswirkung auf Bestandsdaten: keine. Keine Freigabe, keine Rechte, keine Mitgliedschaften. Der Bestandsmandant Wenzel
-- ist von Bereichsfreigaben nicht betroffen. Verträglich mit dem bisherigen Code (kennt 'leads' nicht, schreibt es nicht).
-- Wiederholbar (DROP CONSTRAINT IF EXISTS + ADD). Kurze Sperrwartezeit wie Migration 524.
SET @wc_lead_area_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

ALTER TABLE tenant_area_releases
    DROP CONSTRAINT IF EXISTS chk_tenant_area_release_area;
ALTER TABLE tenant_area_releases
    ADD CONSTRAINT chk_tenant_area_release_area CHECK (area IN ('customers','offers','tenders','revenue','leads'));

ALTER TABLE tenant_area_release_audit
    DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_area;
ALTER TABLE tenant_area_release_audit
    ADD CONSTRAINT chk_tenant_area_audit_area CHECK (area IN ('workspace','customers','offers','tenders','revenue','leads','setup','startvalues'));

SET SESSION lock_wait_timeout=@wc_lead_area_lock_wait;
