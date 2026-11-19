-- 524_revenue_tenant_scope.sql
-- Nutzerauftrag 19.11.2026: „Umsatzdaten mandantenfähig machen“ (Umsatzmodul komplett, Kundenseite mit).
-- Nutzerentscheidungen 19.11.2026: Mandant einer Buchung kommt aus der Quelle (künftiger Translogica-Umsatzimport);
-- „Umsätze“ ist ein eigener Fachbereich in den Mandantenfreigaben (Voraussetzung Kundendaten), Notschalter
-- TENANT_REVENUE_READS (Standard aus = bisheriges Verhalten), keine automatische Rollenrechtevergabe.
-- Zweck:
--   1. revenue_facts.tenant_id (nullable) mit Fremdschlüssel auf app_tenants und Indizes für Mandantenabfragen.
--   2. CHECK-Bedingungen von tenant_area_releases/tenant_area_release_audit um den Bereich 'revenue' erweitern
--      (bisherige Werte bleiben zulässig; Neuanlage der Bedingung prüft die vorhandenen Zeilen).
--   3. Mandantenbereich 'revenue' je vorhandenem Mandanten anlegen, AUSGESCHALTET (is_enabled=0). Freischaltung
--      ausschließlich über /system/settings/tenant-releases durch einen aktiven globalen Sysadmin.
-- Auswirkung auf Bestandsdaten: keine Änderung bestehender Werte. Vorhandene Buchungen behalten tenant_id NULL
-- (nach Migration 523 ist die Tabelle leer). Keine Rollenrechte, keine Freigabe, keine Mitgliedschaften.
-- Reihenfolge: nach 523 ausführen (dann leere Tabelle, ALTER ohne Datenumbau). Läuft auch vor 523 korrekt.
-- Wiederholbar: IF NOT EXISTS bzw. INSERT IGNORE. Kurze Sperrwartezeit wie Migration 479.
SET @wc_revenue_tenant_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE revenue_facts
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL AFTER id,
    ADD INDEX IF NOT EXISTS idx_revenue_fact_tenant_period (tenant_id, period_month),
    ADD INDEX IF NOT EXISTS idx_revenue_fact_tenant_customer (tenant_id, customer_id, period_month);

ALTER TABLE revenue_facts
    ADD CONSTRAINT fk_revenue_fact_tenant FOREIGN KEY IF NOT EXISTS (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT;

ALTER TABLE tenant_area_releases
    DROP CONSTRAINT IF EXISTS chk_tenant_area_release_area;
ALTER TABLE tenant_area_releases
    ADD CONSTRAINT chk_tenant_area_release_area CHECK (area IN ('customers','offers','tenders','revenue'));

ALTER TABLE tenant_area_release_audit
    DROP CONSTRAINT IF EXISTS chk_tenant_area_audit_area;
ALTER TABLE tenant_area_release_audit
    ADD CONSTRAINT chk_tenant_area_audit_area CHECK (area IN ('workspace','customers','offers','tenders','revenue','setup','startvalues'));

INSERT IGNORE INTO tenant_permission_scopes (tenant_id, scope_code, is_enabled)
SELECT t.id, 'revenue', 0 FROM app_tenants t;

SET SESSION lock_wait_timeout=@wc_revenue_tenant_lock_wait;
