-- Sichtbarkeit des kontextbezogenen Wenzel-Hilfesystems.
-- Vorsichtiger Standard: zunächst ausschließlich für Sysadmins.

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('help_visibility_mode', 'sysadmin', 'text', 'Sichtbarkeit Hilfesystem',
     'Mögliche Werte: off, sysadmin, all. Steuert Hilfe-Button, Hilfe-Center und direkte Hilfe-URLs.',
     1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type='text',
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
