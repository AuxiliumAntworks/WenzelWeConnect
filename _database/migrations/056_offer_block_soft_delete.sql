-- v214 / Super-Admin: Bausteine sicher löschen ohne bestehende Angebote zu zerstören
-- Soft-Delete: Stammdaten-Bausteine bleiben als Datensatz erhalten, damit offer_block_instances
-- in alten Angeboten ihre Struktur und Referenz behalten.

ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL AFTER updated_at,
    ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL AFTER deleted_at;

CREATE INDEX IF NOT EXISTS idx_offer_blocks_deleted_at ON offer_blocks (deleted_at);
