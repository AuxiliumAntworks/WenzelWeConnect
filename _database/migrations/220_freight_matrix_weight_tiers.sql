-- Optionale Gewichtsstaffeln und Importhinweise je Preiszeile.
-- Paketpreislisten benötigen mehrere Zeilen mit genau einem Lademittel;
-- deshalb darf die Palettenanzahl innerhalb einer Matrix nicht mehr eindeutig sein.

ALTER TABLE freight_tariff_price_rows
    ADD COLUMN IF NOT EXISTS weight_from_kg DECIMAL(12,3) NULL AFTER pallet_count,
    ADD COLUMN IF NOT EXISTS weight_to_kg DECIMAL(12,3) NULL AFTER weight_from_kg,
    ADD COLUMN IF NOT EXISTS info_text VARCHAR(500) NULL AFTER row_label;

-- Der alte Unique-Index ist nicht in allen Datenbankständen vorhanden.
DROP INDEX IF EXISTS uq_tariff_pallet_row ON freight_tariff_price_rows;

ALTER TABLE freight_tariff_price_rows
    ADD INDEX IF NOT EXISTS idx_tariff_price_rows_set_pallet (tariff_set_id, pallet_count),
    ADD INDEX IF NOT EXISTS idx_tariff_price_rows_set_weight (tariff_set_id, weight_from_kg, weight_to_kg);
