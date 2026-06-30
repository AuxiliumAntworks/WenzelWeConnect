-- v1337: Globale Designeinstellungen für Registerkarten

INSERT INTO design_settings (
    setting_key,
    setting_value,
    setting_type,
    label,
    description,
    is_active,
    created_at,
    updated_at
) VALUES
('tab_design_style', 'modern', 'select', 'Registerkarten: Stil', 'Globaler Darstellungsstil für Registerkarten im Backend.', 1, NOW(), NOW()),
('tab_design_alignment', 'left', 'select', 'Registerkarten: Ausrichtung', 'Globale Ausrichtung der Registerkarten.', 1, NOW(), NOW()),
('tab_design_size', 'standard', 'select', 'Registerkarten: Größe', 'Globale Höhe und Innenabstände der Registerkarten.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
