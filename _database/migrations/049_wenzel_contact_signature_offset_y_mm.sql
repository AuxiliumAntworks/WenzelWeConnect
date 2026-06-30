-- v193: Offset für Unterschrift-Grafik in PDF-Signaturen.
-- Positiver Wert setzt die Grafik optisch um X mm nach oben, ohne die Grafikgröße zu verändern.

ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS signature_offset_y_mm DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER signature_height_mm;

UPDATE wenzel_contacts
SET signature_offset_y_mm = 0.00
WHERE signature_offset_y_mm IS NULL;
