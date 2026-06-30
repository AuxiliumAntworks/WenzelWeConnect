INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('pdf_font_family', 'Helvetica', 'text', 'PDF-Schriftart', 'Schriftart für Angebots-PDFs. Native PDF-Ausgabe unterstützt Helvetica, Times und Courier.', 1, NOW(), NOW()),
('pdf_font_size_base', '10', 'number', 'PDF-Standardtextgröße', 'Standardtextgröße für Angebots-PDFs in Punkt.', 1, NOW(), NOW()),
('pdf_font_size_heading', '16', 'number', 'PDF-Überschriftgröße', 'Überschriftgröße für Angebots-PDFs in Punkt.', 1, NOW(), NOW()),
('pdf_font_size_description', '9', 'number', 'PDF-Beschreibungstext verkleinert', 'Schriftgröße für verkleinerten Beschreibungstext in Angebots-PDFs, z. B. bei Zusatzleistungen.', 1, NOW(), NOW());
