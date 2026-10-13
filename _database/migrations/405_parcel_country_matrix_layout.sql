-- Additive metadata only. Existing matrices remain NULL and retain their behavior.
ALTER TABLE freight_tariff_sets ADD COLUMN IF NOT EXISTS parcel_country_layout LONGTEXT NULL, ALGORITHM=INSTANT;
ALTER TABLE offer_freight_matrices ADD COLUMN IF NOT EXISTS parcel_country_layout LONGTEXT NULL, ALGORITHM=INSTANT;
