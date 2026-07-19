-- Ausschreibungszugriff nach Lesen, Bearbeiten und Credential-Reveal trennen.

INSERT INTO permissions (code,name,description,category,created_at,updated_at) VALUES
    ('tenders.view', 'Ausschreibungen ansehen', 'Ausschreibungen, Dokumente und Preisabfragen ansehen.', 'tenders', NOW(), NOW()),
    ('tenders.edit', 'Ausschreibungen bearbeiten', 'Ausschreibungen, Dokumente, Preisabfragen, Freigaben und Reminder bearbeiten.', 'tenders', NOW(), NOW()),
    ('tenders.credentials.reveal', 'Ausschreibungs-Zugangsdaten anzeigen', 'Entschlüsseltes Kundenportal-Passwort einer Ausschreibung anzeigen oder kopieren.', 'tenders', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),category=VALUES(category),updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN ('tenders.view','tenders.edit','tenders.credentials.reveal')
WHERE r.code IN ('admin','superadmin','sysadmin');
