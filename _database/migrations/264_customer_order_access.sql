ALTER TABLE customer_request_access_tokens
    ADD COLUMN IF NOT EXISTS access_type VARCHAR(20) NOT NULL DEFAULT 'request' AFTER token_prefix,
    ADD COLUMN IF NOT EXISTS pickup_address_id INT UNSIGNED NULL AFTER access_type,
    ADD COLUMN IF NOT EXISTS delivery_address_id INT UNSIGNED NULL AFTER pickup_address_id;

ALTER TABLE customer_request_access_tokens
    DROP INDEX uq_customer_request_access_customer;

ALTER TABLE customer_request_access_tokens
    ADD UNIQUE KEY uq_customer_request_access_customer_type (customer_id, access_type),
    ADD INDEX idx_customer_request_access_pickup_address (pickup_address_id),
    ADD INDEX idx_customer_request_access_delivery_address (delivery_address_id);
