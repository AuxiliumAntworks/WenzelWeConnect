-- v264: Pflicht-Systembaustein Firmenkontaktdaten von Wenzel
-- Zentrale Administration für Zentrale, Rechtliches und Niederlassungen.

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('wenzel_company_contact_central_json', '{"company_name":"Wenzel Logistics GmbH","street":"","zip":"","city":"","country":"Österreich","phone":"","email":"","website":"","uid":"","company_register":"","court":"","legal_notes":""}', 'json', 'Wenzel Zentrale Kontaktdaten', 'Pflichtblock Firmenkontaktdaten für jedes Angebots-PDF.', 1, NOW(), NOW()),
('wenzel_company_contact_branches_json', '[]', 'json', 'Wenzel Niederlassungen', 'Weitere Niederlassungen für den Pflichtblock Firmenkontaktdaten.', 1, NOW(), NOW());
