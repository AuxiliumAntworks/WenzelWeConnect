-- Migration 545: Rechtebereich „leads“ je Mandant einschalten und Rollenstufen wie bei Angeboten setzen
-- Nutzerauftrag 25.11.2026 (_manual/leads-globalmind-aktivierungspruefung.md): Leads möglichst schnell für alle
-- Mandanten aktivieren (Schalter TENANT_LEAD_WORKFLOWS, global). Ohne Bereich „leads“ und Rollenstufen hätten nach
-- dem Einschalten alle Benutzer außer globalen Sysadmins keinen Lead-Zugriff (TenantScopeReadFilter).
-- Nutzerentscheidung 25.11.2026 (Grundwert): Lead-Stufe je Rolle = Angebotsstufe derselben Rolle, alle Mandanten
-- (Stand 25.11.: admin/sales_internal/sales_external/disponent = 3 schreiben, viewer = 2 lesen).
-- Zweck: 1. tenant_permission_scopes 'leads' je Mandant eingeschaltet anlegen.
--        2. tenant_role_permissions 'leads' je Rolle mit der Stufe des Bereichs 'offers' derselben Rolle anlegen.
-- Auswirkung auf Bestandsdaten: nur neue Zeilen. Bereits vorhandene 'leads'-Zeilen (Bereich oder Rollenstufe)
-- bleiben unverändert (INSERT IGNORE). Keine Mitgliedschaften, Einzelrechte oder Administratoren.
-- Wirkung im Betrieb erst mit eingeschaltetem TENANT_LEAD_WORKFLOWS; bis dahin von keinem Ablauf gelesen.
-- Wiederholbar. Kurze Sperrwartezeit.
SET @wc_lead_scope_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

INSERT IGNORE INTO tenant_permission_scopes (tenant_id, scope_code, is_enabled)
SELECT t.id, 'leads', 1 FROM app_tenants t;

INSERT IGNORE INTO tenant_role_permissions (tenant_id, role_id, scope_code, access_level)
SELECT p.tenant_id, p.role_id, 'leads', p.access_level
FROM tenant_role_permissions p
JOIN tenant_permission_scopes s ON s.tenant_id=p.tenant_id AND s.scope_code='leads'
WHERE p.scope_code='offers';

SET SESSION lock_wait_timeout=@wc_lead_scope_lock_wait;
