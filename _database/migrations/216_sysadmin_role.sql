-- Technische Systemadministration oberhalb der fachlichen Superadmins.
-- Die erste Zuweisung erfolgt kontrolliert in der Benutzerverwaltung durch
-- einen Superadmin; danach darf ausschließlich ein Sysadmin diese Rolle
-- zuweisen oder bestehende Sysadmin-Konten verwalten.

INSERT INTO roles
    (name, code, description, is_system, created_at, updated_at)
VALUES
    ('Sysadmin', 'sysadmin', 'Übergeordnete technische Systemadministration. Sieht technische Laufzeit-, Build- und Systemstatusinformationen.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name=VALUES(name),
    description=VALUES(description),
    is_system=1,
    updated_at=NOW();

REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p
WHERE r.code='sysadmin';
