-- v281: Bausteinkategorien entfernen - Bausteinarten sind die einzige fachliche Struktur.
-- Die alte Tabelle offer_block_categories bleibt aus Kompatibilitätsgründen bestehen,
-- wird aber in Navigation und UI nicht mehr verwendet.

ALTER TABLE offer_block_groups
    ADD COLUMN IF NOT EXISTS icon VARCHAR(80) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS color VARCHAR(20) NULL AFTER icon,
    ADD COLUMN IF NOT EXISTS is_required_offer TINYINT(1) NOT NULL DEFAULT 0 AFTER is_active,
    ADD COLUMN IF NOT EXISTS is_required_pdf TINYINT(1) NOT NULL DEFAULT 0 AFTER is_required_offer,
    ADD COLUMN IF NOT EXISTS is_validation_relevant TINYINT(1) NOT NULL DEFAULT 1 AFTER is_required_pdf;

UPDATE offer_block_groups SET
    icon = COALESCE(NULLIF(icon,''), CASE code
        WHEN 'cover' THEN 'file-text'
        WHEN 'intro' THEN 'comment'
        WHEN 'route' THEN 'location'
        WHEN 'freight' THEN 'world'
        WHEN 'surcharges' THEN 'plus-circle'
        WHEN 'terms' THEN 'file-edit'
        ELSE 'folder'
    END),
    is_validation_relevant = 1,
    updated_at = NOW();

UPDATE offer_block_groups
SET is_required_offer=1, is_required_pdf=1, is_validation_relevant=1, updated_at=NOW()
WHERE code IN ('cover','intro','route','freight','company_contact');
