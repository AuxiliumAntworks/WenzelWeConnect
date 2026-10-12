-- Additive only: existing offers and template contents are not reassigned.
ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS service_group_kind VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS service_group_id INT NULL,
    ADD COLUMN IF NOT EXISTS service_group_order INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS service_group_terms TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS service_group_deleted_token VARCHAR(64) NULL, ALGORITHM=INSTANT;
ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS service_group_kinds TEXT NULL,
    ADD COLUMN IF NOT EXISTS service_group_terms TINYINT(1) NULL, ALGORITHM=INSTANT;
ALTER TABLE offer_block_template_sets
    ADD COLUMN IF NOT EXISTS service_groups_json LONGTEXT NULL, ALGORITHM=INSTANT;

CREATE TABLE IF NOT EXISTS offer_service_group_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 offer_id INT NOT NULL,
 actor_id INT NOT NULL,
 action VARCHAR(40) NOT NULL,
 details_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 KEY offer_events (offer_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
