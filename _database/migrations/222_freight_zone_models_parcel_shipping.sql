-- Zonenmodelle für Paketversand eindeutig kennzeichnen.
-- Die Kennzeichnung ist manuell wartbar und wird beim Import einer
-- Paketmatrix mit Gewicht-von/bis-Kopf automatisch gesetzt.

ALTER TABLE freight_zone_models
    ADD COLUMN IF NOT EXISTS is_parcel_shipping TINYINT(1) NOT NULL DEFAULT 0 AFTER description,
    ADD INDEX IF NOT EXISTS idx_freight_zone_models_parcel (is_parcel_shipping, is_active, country_code);
