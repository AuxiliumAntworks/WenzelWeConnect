CREATE TABLE IF NOT EXISTS offer_block_sector_map (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    block_id INT UNSIGNED NOT NULL,
    sector_code VARCHAR(40) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_offer_block_sector_map (block_id, sector_code),
    KEY idx_offer_block_sector_map_block (block_id),
    KEY idx_offer_block_sector_map_sector (sector_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at)
SELECT id, COALESCE(NULLIF(sector_code,''), 'general'), 10, NOW(), NOW()
FROM offer_blocks
WHERE id IS NOT NULL;
