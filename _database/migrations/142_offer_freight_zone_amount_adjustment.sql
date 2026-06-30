ALTER TABLE offer_freight_price_adjustments
  ADD COLUMN IF NOT EXISTS amount_value DECIMAL(12,2) NULL AFTER percent_value;
