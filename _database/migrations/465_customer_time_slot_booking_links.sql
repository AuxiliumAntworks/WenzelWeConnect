-- Additive, repeatable. Existing customers/orders remain unchanged.
-- Requires 464_public_transport_orders.sql. Short metadata-lock wait; retry on lock timeout.
SET @customer_booking_link_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS time_slot_booking_links_json TEXT NULL DEFAULT NULL,
    ALGORITHM=INSTANT;
ALTER TABLE public_transport_orders
    ADD COLUMN IF NOT EXISTS booking_link_json TEXT NULL DEFAULT NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @customer_booking_link_lock_wait_timeout;
