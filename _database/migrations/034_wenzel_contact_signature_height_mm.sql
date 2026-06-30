-- v114: Robuste Migration für Unterschriftshöhe in Millimeter.
-- Wichtig: Diese Migration referenziert signature_height_px absichtlich NICHT,
-- weil diese Spalte auf bestehenden Installationen fehlen kann.

ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS signature_height_mm DECIMAL(5,2) NOT NULL DEFAULT 8.00;

UPDATE wenzel_contacts
SET signature_height_mm = 8.00
WHERE signature_height_mm IS NULL OR signature_height_mm <= 0;
