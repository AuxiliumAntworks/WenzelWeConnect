ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS default_delivery_equipment VARCHAR(80) NULL AFTER load_securing_requirements;

ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS default_delivery_equipment VARCHAR(80) NULL AFTER is_default;
