-- Globale Diagrammfarben für Umsatz- und Deckungsbeitragsauswertungen.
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
('chart_revenue_color', '#82BC21', 'color', 'Diagramm: Umsatz', 'Globale Farbe für Umsatzlinien und Umsatzwerte in Diagrammen.', 1, NOW(), NOW()),
('chart_margin_color', '#111429', 'color', 'Diagramm: Deckungsbeitrag', 'Globale Farbe für Deckungsbeitragslinien und Deckungsbeitragswerte in Diagrammen.', 1, NOW(), NOW()),
('chart_team_color_1', '#82BC21', 'color', 'Diagramm: Teamfarbe 1', 'Erste Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_2', '#111429', 'color', 'Diagramm: Teamfarbe 2', 'Zweite Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_3', '#2F6FA3', 'color', 'Diagramm: Teamfarbe 3', 'Dritte Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_4', '#E7A73D', 'color', 'Diagramm: Teamfarbe 4', 'Vierte Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_5', '#8B5FBF', 'color', 'Diagramm: Teamfarbe 5', 'Fünfte Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_6', '#2A9D8F', 'color', 'Diagramm: Teamfarbe 6', 'Sechste Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_7', '#D96C6C', 'color', 'Diagramm: Teamfarbe 7', 'Siebte Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW()),
('chart_team_color_8', '#65758B', 'color', 'Diagramm: Teamfarbe 8', 'Achte Farbe der globalen Team-Farbpalette.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
