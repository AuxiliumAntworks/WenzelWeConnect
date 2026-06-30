-- v522: strukturregelbasierte Angebots-Engine
-- Idempotent. Runtime-Schema-Ensure ist zusätzlich im Code vorhanden.

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS structure_area VARCHAR(80) NULL AFTER group_code;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS structure_parent_id INT NULL AFTER structure_area;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS structure_manual_order INT NULL AFTER structure_parent_id;
