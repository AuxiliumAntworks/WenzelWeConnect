-- Wartbare Admin-Fußzeile mit dynamischen Benutzer- und Zeitvariablen.

INSERT INTO design_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    ('admin_footer_company_name', 'Wenzel Kalkulation', 'text', 'Admin-Fußzeile: Firmenname', 'Firmenname für die Variable {company}.', 1, NOW(), NOW()),
    ('admin_footer_template', '{company} · Professioneller Admin-Bereich · {username} · {date} · {time}', 'text', 'Admin-Fußzeile: Vorlage', 'Variablen: {company}, {username}, {date}, {time}; einfache und doppelte geschweifte Klammern sind zulässig.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
