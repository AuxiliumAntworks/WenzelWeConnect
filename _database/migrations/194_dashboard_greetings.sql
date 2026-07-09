CREATE TABLE IF NOT EXISTS dashboard_greeting_quotes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_text VARCHAR(500) NOT NULL,
    time_scope VARCHAR(20) NOT NULL DEFAULT 'all',
    category VARCHAR(80) NOT NULL DEFAULT 'Alltag',
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_dashboard_greeting_quote_scope (quote_text(191), time_scope),
    KEY idx_dashboard_greeting_scope_active (time_scope, is_active),
    KEY idx_dashboard_greeting_active_sort (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO dashboard_greeting_quotes (quote_text, time_scope, category, sort_order, is_active, created_by, created_at, updated_at)
VALUES
('Heute ist ein guter Tag, um Dinge klarer, schneller und besser zu machen.', 'all', 'Alltag', 100, 1, NULL, NOW(), NOW()),
('Ein guter Start beginnt mit Überblick. Der Rest ist saubere Arbeit.', 'morning', 'Start', 110, 1, NULL, NOW(), NOW()),
('Kurz sortieren, dann mit Tempo weiter. Genau dafür ist WeConnect da.', 'morning', 'Start', 120, 1, NULL, NOW(), NOW()),
('Halbzeit im Tag: gute Entscheidungen schlagen lange Wege.', 'midday', 'Fokus', 130, 1, NULL, NOW(), NOW()),
('Der Nachmittag gehört den Dingen, die wirklich vorankommen sollen.', 'afternoon', 'Fokus', 140, 1, NULL, NOW(), NOW()),
('Noch ein sauberer Abschluss, dann darf der Tag landen.', 'evening', 'Abschluss', 150, 1, NULL, NOW(), NOW())
ON DUPLICATE KEY UPDATE updated_at = VALUES(updated_at);

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('dashboard_greeting_ai_endpoint', 'https://api.openai.com/v1/chat/completions', 'text', 'Startseiten-Begrüßung KI-Endpunkt', 'OpenAI-kompatibler Chat-Completions-Endpunkt für die Befüllung der Sprüche.', 1, NOW(), NOW()),
('dashboard_greeting_ai_model', '', 'text', 'Startseiten-Begrüßung KI-Modell', 'Modellname für die KI-Befüllung der Startseiten-Sprüche.', 1, NOW(), NOW()),
('dashboard_greeting_ai_api_key_encrypted', '', 'text', 'Startseiten-Begrüßung KI API-Key', 'Verschlüsselter API-Key für die KI-Befüllung der Startseiten-Sprüche.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
