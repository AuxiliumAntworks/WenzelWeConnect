-- Additive, repeatable; no historical offers or catalog assignments are rewritten.
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS piece_goods_scope VARCHAR(16) NOT NULL DEFAULT 'standard',
    ALGORITHM=INSTANT;
