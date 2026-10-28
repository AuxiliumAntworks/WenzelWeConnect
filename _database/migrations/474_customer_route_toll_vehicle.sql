-- Optional vehicle facts; legacy routes remain NULL. No automatic tariff calculation.
ALTER TABLE customer_routes
    ADD COLUMN IF NOT EXISTS toll_vehicle_json LONGTEXT NULL
    CHECK (toll_vehicle_json IS NULL OR JSON_VALID(toll_vehicle_json)),
    ALGORITHM=INSTANT, LOCK=NONE;
