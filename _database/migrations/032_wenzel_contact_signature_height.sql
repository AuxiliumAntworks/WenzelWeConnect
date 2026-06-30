ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS signature_height_px INT UNSIGNED NOT NULL DEFAULT 32 AFTER signature_svg_path;

UPDATE wenzel_contacts
SET signature_height_px = 32
WHERE signature_height_px IS NULL OR signature_height_px = 0;
