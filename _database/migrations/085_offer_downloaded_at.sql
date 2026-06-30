ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS downloaded_at DATETIME NULL AFTER delivered_at,
    ADD INDEX IF NOT EXISTS idx_offers_downloaded_at (downloaded_at);
