INSERT INTO design_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('admin_brand_title', 'Wenzel Admin', 'text', 'Header: Haupttitel', 'Text oben links im Admin-Header.', 1, NOW(), NOW()),
('admin_brand_subtitle', 'Angebots- und Kalkulationstool', 'text', 'Header: Untertitel', 'Kleiner Text unter dem Haupttitel im Admin-Header.', 1, NOW(), NOW()),
('login_brand_subtitle', 'Einheitlicher Backend-Zugang', 'text', 'Login: Untertitel', 'Kleiner Text unter dem Haupttitel auf Login- und Authentifizierungsseiten.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
