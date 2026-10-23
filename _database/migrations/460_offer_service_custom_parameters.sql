-- Additive and repeatable. Existing price_mode ENUM and rows remain unchanged.
SET @custom_parameter_lock_wait_timeout = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_service_options
    ADD COLUMN IF NOT EXISTS custom_price_mode VARCHAR(64) NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @custom_parameter_lock_wait_timeout;
