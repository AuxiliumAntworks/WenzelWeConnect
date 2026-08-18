ALTER TABLE customer_request_access_tokens
    ADD COLUMN IF NOT EXISTS allowed_service_types LONGTEXT NULL AFTER delivery_address_id,
    ADD COLUMN IF NOT EXISTS allowed_package_types LONGTEXT NULL AFTER allowed_service_types,
    ADD COLUMN IF NOT EXISTS allow_dangerous_goods TINYINT(1) NOT NULL DEFAULT 1 AFTER allowed_package_types;
