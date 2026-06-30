INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('offers.tariffs', 'Frachttarife verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code = 'offers.tariffs'
WHERE r.code = 'superadmin' OR r.name = 'Superadmin';

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN ('offers.view','offers.edit','offers.calculate','offers.templates','offers.blocks','offers.tariffs')
WHERE r.code = 'superadmin' OR r.name = 'Superadmin';
