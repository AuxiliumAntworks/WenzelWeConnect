-- Einmalige Bestandszuordnung; manuell auf der gewuenschten Datenbank ausfuehren.
-- Voraussetzung: Migration 340_tenant_administration.sql ist eingespielt.
-- Alle vorhandenen users, auch gesperrte/deaktivierte Konten, werden zugeordnet.
-- Kontostatus, Rollen, Rechte und operative Mandantenfreigabe bleiben unveraendert.
-- Bestehende Mitgliedschaften (auch disabled) bleiben unveraendert.
-- Direkter SQL-Backfill ohne personenbezogenen Eintrag in tenant_membership_audit.

START TRANSACTION;

INSERT INTO user_tenant_memberships (user_id, tenant_id, status)
SELECT u.id, t.id, 'active'
FROM users AS u
JOIN app_tenants AS t ON t.code = 'wenzel'
WHERE NOT EXISTS (
    SELECT 1
    FROM user_tenant_memberships AS m
    WHERE m.user_id = u.id AND m.tenant_id = t.id
);

SELECT ROW_COUNT() AS neu_zugeordnete_benutzer;

COMMIT;

-- Erwartung: genau eine Zeile, fehlende_zuordnungen = 0.
-- Keine Ergebniszeile bedeutet: Mandant wenzel fehlt; nichts wurde zugeordnet.
SELECT t.code AS mandant,
       (SELECT COUNT(*) FROM users) AS benutzer_gesamt,
       (SELECT COUNT(*) FROM user_tenant_memberships AS m
        WHERE m.tenant_id = t.id) AS zugeordnete_benutzer,
       (SELECT COUNT(*) FROM users AS u
        WHERE NOT EXISTS (
            SELECT 1 FROM user_tenant_memberships AS m
            WHERE m.user_id = u.id AND m.tenant_id = t.id
        )) AS fehlende_zuordnungen
FROM app_tenants AS t
WHERE t.code = 'wenzel';
