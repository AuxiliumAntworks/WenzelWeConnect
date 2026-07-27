ALTER TABLE customer_contact_address_book_sync
    ADD COLUMN IF NOT EXISTS payload_hash CHAR(64) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS last_status VARCHAR(30) NOT NULL DEFAULT 'never';
