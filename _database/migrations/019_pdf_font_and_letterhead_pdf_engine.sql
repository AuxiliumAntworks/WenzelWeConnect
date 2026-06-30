INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('pdf_font_family', 'Helvetica', 'text', 'PDF-Schriftart', 'Schriftart für Angebots-PDFs. Mit mPDF sind hochgeladene Fonts bzw. Webfonts vorgesehen.', 1, NOW(), NOW()),
('pdf_font_size_base', '10', 'number', 'PDF-Basisschriftgröße', 'Basisschriftgröße für Angebots-PDFs in Punkt.', 1, NOW(), NOW()),
('pdf_font_size_heading', '16', 'number', 'PDF-Überschriftgröße', 'Überschriftgröße für Angebots-PDFs in Punkt.', 1, NOW(), NOW()),
('pdf_engine', 'auto', 'text', 'PDF-Engine', 'auto = mPDF mit Briefpapier, wenn installiert; sonst native Ausgabe.', 1, NOW(), NOW()),
('pdf_use_letterhead', '1', 'boolean', 'Briefpapier verwenden', 'Hochgeladenes Briefpapier-PDF als Hintergrund der Angebots-PDFs verwenden.', 1, NOW(), NOW());
