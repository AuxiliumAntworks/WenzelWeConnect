INSERT INTO permissions (code, name, description, category, created_at, updated_at)
VALUES ('tenders.analytics', 'Ausschreibungsauswertung anzeigen', 'Erlaubt die kundenübergreifende Auswertung von Ausschreibungen nach Status und Zeitraum.', 'tenders', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), category=VALUES(category), updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code='tenders.analytics'
WHERE r.code IN ('admin','superadmin','sysadmin');
