ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS name_addition VARCHAR(255) NULL AFTER name;
