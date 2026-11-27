-- Migration 538: Frachtmatrix angebotsgebunden – Schema (Paket 2)
-- Nutzerauftrag 23.11.2026 (_manual/frachtmatrix-angebotsgebunden.md): Frachtmatrix inkl. Zonen, PLZ und
-- Paketversand-Kennzeichen wird nur noch im jeweiligen Angebot/Baustein gespeichert; zentrale Zonenmodelle entfallen.
-- Zweck: Eigentum einer Matrix am Angebot/Baustein und Kopien der bisher live gelesenen Zonenmodell-Angaben.
--   freight_tariff_sets: owner_offer_id, owner_block_instance_id (Eigentum), source_offer_matrix_id (Herkunft aus dem
--   Angebots-Abbild, Migration 539), migrated_from_tariff_set_id (Herkunft bisherige Matrix), zone_model_name,
--   zone_model_sender_location, is_parcel_shipping (Kopie statt Live-Lesen des Zonenmodells).
--   freight_tariff_zones: migrated_from_zone_id; freight_tariff_price_rows: source_offer_matrix_row_id,
--   migrated_from_price_row_id (Herkunft).
-- Auswirkung auf Bestandsdaten: keine; nur neue, leere bzw. mit 0 vorbelegte Spalten und Indizes.
-- Wiederholbar (ADD COLUMN/INDEX IF NOT EXISTS).

ALTER TABLE freight_tariff_sets
    ADD COLUMN IF NOT EXISTS owner_offer_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS owner_block_instance_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS source_offer_matrix_id INT NULL,
    ADD COLUMN IF NOT EXISTS migrated_from_tariff_set_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS zone_model_name VARCHAR(180) NULL,
    ADD COLUMN IF NOT EXISTS zone_model_sender_location VARCHAR(180) NULL,
    ADD COLUMN IF NOT EXISTS is_parcel_shipping TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE freight_tariff_sets
    ADD INDEX IF NOT EXISTS idx_freight_tariff_sets_owner (owner_offer_id, owner_block_instance_id),
    ADD UNIQUE INDEX IF NOT EXISTS uq_freight_tariff_sets_source_matrix (source_offer_matrix_id);

ALTER TABLE freight_tariff_zones
    ADD COLUMN IF NOT EXISTS migrated_from_zone_id INT UNSIGNED NULL;

ALTER TABLE freight_tariff_price_rows
    ADD COLUMN IF NOT EXISTS source_offer_matrix_row_id INT NULL,
    ADD COLUMN IF NOT EXISTS migrated_from_price_row_id INT UNSIGNED NULL;

ALTER TABLE freight_tariff_price_rows
    ADD UNIQUE INDEX IF NOT EXISTS uq_freight_tariff_price_rows_source_row (source_offer_matrix_row_id);
