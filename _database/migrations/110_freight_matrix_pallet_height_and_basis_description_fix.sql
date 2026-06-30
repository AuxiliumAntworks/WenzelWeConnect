-- v485: Matrix-Grunddaten Beschreibung speichern + Palettenhöhe
-- Ergänzt die Palettenhöhe auf Stammmatrix-Ebene. Angebotsindividuelle Werte werden im Baustein-data_json gespeichert.

ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS pallet_height_cm DECIMAL(8,2) NULL AFTER pallet_width_cm;
