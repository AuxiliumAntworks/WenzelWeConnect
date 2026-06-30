-- KAL: Phase 1 Angebotsprüfung - Bausteinkategorien professionalisieren
-- Bestehende Installationen defensiv erweitern.

ALTER TABLE offer_block_categories
    ADD COLUMN IF NOT EXISTS icon VARCHAR(80) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS color VARCHAR(20) NULL AFTER icon,
    ADD COLUMN IF NOT EXISTS is_required_offer TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active,
    ADD COLUMN IF NOT EXISTS is_required_pdf TINYINT(1) NOT NULL DEFAULT 0 AFTER is_required_offer,
    ADD COLUMN IF NOT EXISTS is_validation_relevant TINYINT(1) NOT NULL DEFAULT 1 AFTER is_required_pdf;

UPDATE offer_block_categories SET
    icon = COALESCE(NULLIF(icon,''), CASE code
        WHEN 'cover' THEN 'file-text'
        WHEN 'intro' THEN 'comment'
        WHEN 'freight' THEN 'world'
        WHEN 'terms' THEN 'file-edit'
        WHEN 'custom' THEN 'pencil'
        ELSE 'folder'
    END),
    is_validation_relevant = 1,
    updated_at = NOW();

UPDATE offer_block_categories SET is_required_offer=1, is_required_pdf=1 WHERE code IN ('cover','intro','freight','terms');

INSERT IGNORE INTO offer_block_categories (code, name, description, icon, color, sort_order, is_active, is_required_offer, is_required_pdf, is_validation_relevant, created_at, updated_at) VALUES
('destinations', 'Destinationen', 'Abhol- und Lieferdestinationen inklusive Zonen-/Routenlogik.', 'location', NULL, 35, 1, 1, 1, 1, NOW(), NOW()),
('transit_times', 'Laufzeiten', 'Laufzeiten und wählbare Serviceoptionen.', 'clock', NULL, 45, 1, 0, 0, 1, NOW(), NOW()),
('additional_services', 'Zusatzleistungen', 'Zusatzleistungen, Aufpreise und Servicezuschläge.', 'plus-circle', NULL, 50, 1, 0, 0, 1, NOW(), NOW()),
('company_contact', 'Firmenkontakt', 'Pflichtblock mit Wenzel-Firmendaten und Niederlassungen.', 'receiver', NULL, 95, 1, 1, 1, 1, NOW(), NOW()),
('texts', 'Texte', 'Freitexte, Hinweise und variable Textbausteine.', 'file-edit', NULL, 80, 1, 0, 0, 1, NOW(), NOW());

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='destinations'
SET b.category_id=c.id, b.updated_at=NOW()
WHERE b.code LIKE '%destination%';

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='transit_times'
SET b.category_id=c.id, b.updated_at=NOW()
WHERE b.code LIKE '%transit%' OR b.name LIKE '%Laufzeit%';

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='additional_services'
SET b.category_id=c.id, b.updated_at=NOW()
WHERE b.code LIKE '%additional%' OR b.name LIKE '%Zusatzleistung%';

UPDATE offer_blocks b
JOIN offer_block_categories c ON c.code='company_contact'
SET b.category_id=c.id, b.updated_at=NOW()
WHERE b.code LIKE '%company_contact%' OR b.code LIKE '%company.contact%' OR b.name LIKE '%Firmenkontakt%';
