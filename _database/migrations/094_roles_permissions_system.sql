-- v390 Benutzerrollen und Berechtigungssystem
-- Idempotenz-Fix: permissions, roles und role_permissions sind mehrfach ohne Duplicate-Key-Warnungen ausführbar.
-- Ergänzt fachliche Standardrechte und Standardrollen ohne bestehende Daten zu überschreiben.

INSERT INTO permissions (code, name, description, category, created_at, updated_at) VALUES
('roles.manage', 'Rollen und Berechtigungen verwalten', 'Rollen anlegen, bearbeiten und Berechtigungen zuweisen.', 'users', NOW(), NOW()),
('settings.offers', 'Angebotseinstellungen verwalten', 'Zentrale Angebotseinstellungen, Nummernkreise und Portaloptionen verwalten.', 'settings', NOW(), NOW()),
('settings.blocks', 'Bausteine und Vorlagen verwalten', 'Bausteinarten, Bausteine, Vorlagen, Mustertexte und Variablen verwalten.', 'blocks', NOW(), NOW()),
('settings.prices', 'Preise und Frachtkosten verwalten', 'Frachtkosten, Leistungen, Preiswartung und Importfunktionen verwalten.', 'blocks', NOW(), NOW()),
('mail.manage', 'Mailfunktionen verwalten', 'Mailvorlagen, SMTP/Microsoft-365-Einstellungen und Testversand verwalten.', 'communication', NOW(), NOW()),
('customers.notes', 'Interne Kundennotizen sehen', 'Interne Hinweise zu Kunden im Adminbereich sehen.', 'customers', NOW(), NOW()),
('offers.send', 'Angebote senden', 'Angebote per Mail versenden und Kundenlinks nutzen.', 'offers', NOW(), NOW()),
('offers.portal', 'Kundenportal verwalten', 'Portalstatus, Kundenlink und Kundenportal-Funktionen nutzen.', 'offers', NOW(), NOW()),
('offers.delete', 'Angebote löschen/stornieren', 'Kritische Aktionen an Angeboten ausführen.', 'offers', NOW(), NOW())
ON DUPLICATE KEY UPDATE
 name = VALUES(name),
 description = VALUES(description),
 category = VALUES(category),
 updated_at = NOW();

INSERT INTO roles (name, code, description, is_system, created_at, updated_at) VALUES
('Administrator', 'admin', 'Adminrechte ohne technische Systemhoheit.', 0, NOW(), NOW()),
('Innendienst', 'sales_internal', 'Angebote erstellen, bearbeiten, senden und Kunden betreuen.', 0, NOW(), NOW()),
('Außendienst', 'sales_external', 'Eigene Angebote und Kunden einsehen und bearbeiten.', 0, NOW(), NOW()),
('Lesender Zugriff', 'viewer', 'Nur lesender Zugriff auf Kunden und Angebote.', 0, NOW(), NOW())
ON DUPLICATE KEY UPDATE
 name = VALUES(name),
 description = VALUES(description),
 updated_at = NOW();

-- Superadmin bleibt Vollzugriff.
REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.code='superadmin';

-- Administrator: breite fachliche Rechte, aber keine implizite Superadmin-Sonderlogik.
REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
 'backend.access','customers.view','customers.edit','customers.notes',
 'offers.view','offers.edit','offers.calculate','offers.templates','offers.send','offers.portal','offers.delete',
 'settings.design','settings.offers','settings.blocks','settings.prices','mail.manage',
 'users.manage','roles.manage','networks.manage','system.view'
) WHERE r.code='admin';

-- Innendienst.
REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
 'backend.access','customers.view','customers.edit','customers.notes',
 'offers.view','offers.edit','offers.calculate','offers.templates','offers.send','offers.portal',
 'settings.blocks','settings.prices'
) WHERE r.code='sales_internal';

-- Außendienst.
REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
 'backend.access','customers.view','customers.notes','offers.view','offers.edit','offers.send','offers.portal'
) WHERE r.code='sales_external';

-- Viewer.
REPLACE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN (
 'backend.access','customers.view','offers.view','system.view'
) WHERE r.code='viewer';
