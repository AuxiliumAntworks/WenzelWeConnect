INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('users.manage', 'Benutzer verwalten', 'users', NOW(), NOW()),
('networks.manage', 'IP-Absicherung verwalten', 'security', NOW(), NOW()),
('system.view', 'Systemstatus anzeigen', 'system', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions WHERE code IN ('users.manage','networks.manage','system.view');
