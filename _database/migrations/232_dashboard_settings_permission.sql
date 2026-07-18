-- Dashboard-Begrüßungen und zugehörige KI-Konfiguration absichern.
-- Die bisher berechtigten administrativen Rollen behalten ihren Zugriff.

INSERT INTO permissions
    (code, name, description, category, created_at, updated_at)
VALUES
    ('settings.dashboard', 'Dashboard-Einstellungen verwalten',
     'Dashboard-Begrüßungen, Zeitsteuerung und zugehörige KI-Konfiguration verwalten.',
     'settings', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name=VALUES(name),
    description=VALUES(description),
    category=VALUES(category),
    updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code='settings.dashboard'
WHERE r.code IN ('admin', 'superadmin', 'sysadmin');
