-- v1271: Schnell-Preisanfragen ohne Angebotszwang + spätere Übernahme in freight.spot
ALTER TABLE spot_price_requests
  MODIFY offer_id INT UNSIGNED NULL,
  MODIFY block_instance_id INT UNSIGNED NULL;

ALTER TABLE spot_price_requests
  ADD COLUMN IF NOT EXISTS customer_id INT UNSIGNED NULL AFTER block_instance_id,
  ADD COLUMN IF NOT EXISTS customer_contact_id INT UNSIGNED NULL AFTER customer_id,
  ADD COLUMN IF NOT EXISTS source_code VARCHAR(30) NOT NULL DEFAULT 'quick' AFTER status_code;

CREATE INDEX IF NOT EXISTS idx_spot_price_customer ON spot_price_requests (customer_id);
