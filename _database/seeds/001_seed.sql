INSERT IGNORE INTO roles (id, name, code, description, is_system, created_at, updated_at)
VALUES (1, 'Superadmin', 'superadmin', 'Vollzugriff', 1, NOW(), NOW());

INSERT IGNORE INTO permissions (code, name, category, created_at, updated_at) VALUES
('backend.access', 'Backend betreten', 'backend', NOW(), NOW()),
('customers.view', 'Kunden anzeigen', 'customers', NOW(), NOW()),
('customers.edit', 'Kunden bearbeiten', 'customers', NOW(), NOW()),
('settings.design', 'Design bearbeiten', 'settings', NOW(), NOW()),
('users.manage', 'Benutzer verwalten', 'users', NOW(), NOW()),
('networks.manage', 'IP-Absicherung verwalten', 'security', NOW(), NOW()),
('system.view', 'Systemstatus anzeigen', 'system', NOW(), NOW()),
('offers.view', 'Angebote anzeigen', 'offers', NOW(), NOW()),
('offers.edit', 'Angebote bearbeiten', 'offers', NOW(), NOW()),
('offers.calculate', 'Kalkulationen bearbeiten', 'offers', NOW(), NOW()),
('offers.templates', 'Angebotsvorlagen verwalten', 'offers', NOW(), NOW());

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT 1, id FROM permissions;

INSERT IGNORE INTO external_systems (code, name, description, is_active, created_at, updated_at) VALUES
('SN', 'Shipping.net', 'Kundennummer in Shipping.net', 1, NOW(), NOW()),
('TL', 'Translogica', 'Kundennummer in Translogica', 1, NOW(), NOW());

INSERT IGNORE INTO design_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('color_primary', '#82BC21', 'color', 'Logofarbe / Primärfarbe', 'Primäre Markenfarbe', 1, NOW(), NOW()),
('color_background_dark', '#111429', 'color', 'Hintergrund auffällig', 'Dunkler auffälliger Hintergrund', 1, NOW(), NOW()),
('color_background_light', '#F5F5F5', 'color', 'Hintergrund dezent', 'Dezenter hellgrauer Hintergrund', 1, NOW(), NOW()),
('color_text', '#000000', 'color', 'Schriftfarbe', 'Standard-Schriftfarbe', 1, NOW(), NOW()),
('font_family', 'Montserrat', 'font', 'Schriftart', 'Google Font Montserrat', 1, NOW(), NOW()),
('header_logo_height', '44', 'number', 'Navbar-Logohöhe', 'Höhe des Logos in der dunklen Navbar in Pixel', 1, NOW(), NOW()),
('login_logo_height', '92', 'number', 'Login-Logohöhe', 'Höhe des Logos auf der Login-Seite in Pixel', 1, NOW(), NOW());

INSERT IGNORE INTO branding_assets (asset_key, asset_type, name, file_path, mime_type, is_svg, is_active, created_at, updated_at) VALUES
('main_logo', 'logo', 'Wenzel Hauptlogo', 'storage/branding/logos/wenzel-logo.svg', 'image/svg+xml', 1, 1, NOW(), NOW()),
('main_logo_dark', 'logo', 'Wenzel Logo für dunklen Hintergrund', 'storage/branding/logos/wenzel-logo-dark.svg', 'image/svg+xml', 1, 1, NOW(), NOW()),
('main_icon', 'icon', 'Wenzel Icon', 'storage/branding/logos/wenzel-icon.svg', 'image/svg+xml', 1, 1, NOW(), NOW());
