-- Mail-/SMTP-/M365-Einstellungen und OAuth-Aktionen absichern.
-- Credential-Änderungen werden im Anwendungscode zusätzlich auf Superadmins begrenzt.

INSERT INTO permissions
    (code, name, description, category, created_at, updated_at)
VALUES
    ('settings.mail', 'Mail-Einstellungen verwalten',
     'Systemmail-, SMTP-, Microsoft-365- und Archiv-BCC-Einstellungen verwalten.',
     'settings', NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name=VALUES(name), description=VALUES(description), category=VALUES(category), updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code='settings.mail'
WHERE r.code IN ('admin', 'superadmin', 'sysadmin');
