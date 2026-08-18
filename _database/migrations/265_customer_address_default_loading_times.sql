ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS default_loading_time_from TIME NULL AFTER default_delivery_equipment,
    ADD COLUMN IF NOT EXISTS default_loading_time_to TIME NULL AFTER default_loading_time_from;

ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS default_loading_time_from TIME NULL AFTER default_delivery_equipment,
    ADD COLUMN IF NOT EXISTS default_loading_time_to TIME NULL AFTER default_loading_time_from;
