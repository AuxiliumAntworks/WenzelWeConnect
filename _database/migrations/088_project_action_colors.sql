-- v364: Globale Aktionsfarben nach Ampelprinzip projektweit
-- Ersetzt die rein kundenportalbezogenen Farbschlüssel durch allgemein verwendbare Projektfarben.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
SELECT 'project_action_color_accept', COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='customer_portal_color_accept' LIMIT 1), '#82BC21'), 'text', 'Projekt: Annehmen-Farbe', 'Globale Ampelfarbe für positive Aktionen wie Angebot annehmen.', 1, NOW(), NOW()
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
SELECT 'project_action_color_change', COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='customer_portal_color_change' LIMIT 1), '#FBBA02'), 'text', 'Projekt: Änderungs-Farbe', 'Globale Ampelfarbe für Prüf-/Änderungsaktionen.', 1, NOW(), NOW()
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
SELECT 'project_action_color_reject', COALESCE((SELECT setting_value FROM offer_settings WHERE setting_key='customer_portal_color_reject' LIMIT 1), '#D93025'), 'text', 'Projekt: Ablehnen-Farbe', 'Globale Ampelfarbe für negative Aktionen wie Angebot ablehnen.', 1, NOW(), NOW()
ON DUPLICATE KEY UPDATE
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
