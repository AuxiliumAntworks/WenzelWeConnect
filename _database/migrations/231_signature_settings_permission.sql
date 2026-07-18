-- Zugriff auf globale Signatureinstellungen und AD-Writeback absichern.
-- Die bisher berechtigten administrativen Rollen behalten ihren Zugriff.

INSERT INTO permissions
    (code, name, description, category, created_at, updated_at)
VALUES
    ('settings.signatures', 'Signatureinstellungen verwalten',
     'Globale Signaturvorlagen, Feldregeln und AD-/Microsoft-365-Writeback verwalten.',
     'settings', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name=VALUES(name),
    description=VALUES(description),
    category=VALUES(category),
    updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code='settings.signatures'
WHERE r.code IN ('admin', 'superadmin', 'sysadmin');
