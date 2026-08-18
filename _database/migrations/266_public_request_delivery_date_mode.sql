ALTER TABLE public_lead_requests
    ADD COLUMN IF NOT EXISTS delivery_date_mode VARCHAR(20) NOT NULL DEFAULT 'specific' AFTER delivery_equipment;
