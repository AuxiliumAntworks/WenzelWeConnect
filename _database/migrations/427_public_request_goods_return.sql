-- Additive field; old forms and requests remain compatible. No historical data rewrite.
ALTER TABLE public_lead_requests
    ADD COLUMN IF NOT EXISTS goods_return TINYINT(1) NOT NULL DEFAULT 0;
