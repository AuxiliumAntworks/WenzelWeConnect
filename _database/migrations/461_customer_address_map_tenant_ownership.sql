-- Additive prerequisites only. Never infer owners from shared customers or enable a runtime path.
-- Legacy writers can continue inserting NULL until the separately verified cutover.
SET @wc_map_previous_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE customer_address_maps
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL,
    ALGORITHM=INSTANT;
ALTER TABLE customer_address_maps
    ADD INDEX IF NOT EXISTS idx_tenant_customer_map (tenant_id,customer_id,created_at,id),
    ADD INDEX IF NOT EXISTS idx_customer_map_image (image_name),
    ALGORITHM=INPLACE, LOCK=NONE;
-- Reverse lookup indexes keep ownership checks from locking unrelated offer/lead links.
ALTER TABLE offer_address_maps
    ADD INDEX IF NOT EXISTS idx_offer_address_map_map (map_id,offer_id),
    ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE lead_address_maps
    ADD INDEX IF NOT EXISTS idx_lead_address_map_map (map_id,lead_id),
    ALGORITHM=INPLACE, LOCK=NONE;
CREATE TABLE IF NOT EXISTS tenant_address_map_legacy_binding (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    tenant_id INT UNSIGNED NULL,
    prepared_by INT UNSIGNED NULL,
    prepared_at DATETIME(6) NULL,
    activated_at DATETIME(6) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO tenant_address_map_legacy_binding(id) VALUES(1);
SET SESSION lock_wait_timeout=@wc_map_previous_lock_wait;
