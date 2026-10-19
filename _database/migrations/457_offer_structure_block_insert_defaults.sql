-- Additive, repeatable. No backfill and no updates to existing offers/instances.
-- Short metadata-lock wait; retry the complete migration if a busy table blocks it.
SET @structure_insert_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
CREATE TABLE IF NOT EXISTS offer_structure_block_defaults (
    block_id INT UNSIGNED NOT NULL PRIMARY KEY,
    area_key VARCHAR(80) NULL,
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS structure_fixed_area_key VARCHAR(80) NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout = @structure_insert_lock_wait;
