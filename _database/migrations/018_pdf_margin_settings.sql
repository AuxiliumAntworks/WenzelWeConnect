INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('pdf_margin_left_mm', '15', 'number', 'PDF-Seitenrand links', 'Linker Seitenrand für Angebots-PDFs in Millimeter.', 1, NOW(), NOW()),
('pdf_margin_right_mm', '15', 'number', 'PDF-Seitenrand rechts', 'Rechter Seitenrand für Angebots-PDFs in Millimeter.', 1, NOW(), NOW()),
('pdf_margin_top_mm', '20', 'number', 'PDF-Seitenrand oben', 'Oberer Seitenrand für Angebots-PDFs in Millimeter.', 1, NOW(), NOW()),
('pdf_margin_bottom_mm', '20', 'number', 'PDF-Seitenrand unten', 'Unterer Seitenrand für Angebots-PDFs in Millimeter.', 1, NOW(), NOW());
