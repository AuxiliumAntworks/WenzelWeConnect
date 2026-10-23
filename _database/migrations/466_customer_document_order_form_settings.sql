-- Customer-specific document-order form settings. Additive and repeatable.
SET @document_form_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS document_order_internal_to TEXT NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS document_order_booking_link_id CHAR(64) NULL DEFAULT NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @document_form_lock_wait_timeout;
