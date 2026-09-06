ALTER TABLE transport_vehicles
    ADD COLUMN body_code VARCHAR(10) NOT NULL DEFAULT 'unknown',
    ADD COLUMN body_certificate TEXT NULL,
    ADD COLUMN load_plan_ref TEXT NULL,
    ADD COLUMN load_limits TEXT NULL;
