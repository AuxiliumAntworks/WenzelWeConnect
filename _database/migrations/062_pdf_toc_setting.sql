INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('pdf_toc_enabled', '0', 'boolean', 'PDF-Inhaltsverzeichnis aktiv', 'Wenn aktiv, wird im Angebots-PDF nach Deckblatt und Einleitungsseite ein Inhaltsverzeichnis eingefügt.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
  setting_type = VALUES(setting_type),
  label = VALUES(label),
  description = VALUES(description),
  is_active = 1,
  updated_at = NOW();
