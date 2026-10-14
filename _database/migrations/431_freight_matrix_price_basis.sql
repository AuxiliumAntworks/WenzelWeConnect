-- Additive metadata only. NULL keeps all historical matrices and prices unchanged.
ALTER TABLE freight_tariff_sets ADD COLUMN IF NOT EXISTS import_price_basis VARCHAR(2) NULL;
ALTER TABLE offer_freight_matrices ADD COLUMN IF NOT EXISTS import_price_basis VARCHAR(2) NULL;
