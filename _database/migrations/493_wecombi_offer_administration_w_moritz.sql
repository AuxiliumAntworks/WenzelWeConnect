-- Nutzerentscheidung 09.11.2026: Das WeCombi-Konto w.moritz@wecombi-intermodal.com wird Angebots-Administrator
-- (Verwaltungsstufe 3, Bereich „offers“) im Mandanten WeCombi. Anlass: Die Pflege der WeCombi-PDF-Vorlagen
-- (z. B. Deckblatt der Jahresofferte) ist im Mandanten nur der Angebots-Administration oder einem globalen Sysadmin
-- erlaubt (TenantOfferTemplateMaintenance, Entscheidung T7); für WeCombi war niemand eingetragen, und eine
-- Oberfläche zum Ernennen gibt es nicht.
-- Wirkung: Das Konto darf die WeCombi-Vorlagen und -Mustertexte pflegen und die Angebots-Rechte im Mandanten
-- WeCombi verwalten. Keine globale Sysadmin-Rolle, keine Rechte in anderen Mandanten.
-- Auswirkung auf Bestandsdaten: genau eine neue Zeile in tenant_permission_administrators; nur wenn Konto aktiv,
-- Mitgliedschaft in WeCombi aktiv und Bereich „offers“ dort eingeschaltet ist. Eine bereits vorhandene Zuordnung
-- bleibt unverändert. Keine Änderung bestehender Zeilen. Wiederholbar.

INSERT INTO tenant_permission_administrators (user_id,tenant_id,scope_code,max_access_level)
SELECT u.id,t.id,'offers',3
FROM users u
JOIN app_tenants t ON t.code='wecombi'
JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id AND m.status='active'
JOIN tenant_permission_scopes s ON s.tenant_id=t.id AND s.scope_code='offers' AND s.is_enabled=1
WHERE LOWER(u.email)='w.moritz@wecombi-intermodal.com' AND u.status='active'
AND NOT EXISTS (SELECT 1 FROM tenant_permission_administrators a WHERE a.user_id=u.id AND a.tenant_id=t.id AND a.scope_code='offers');
