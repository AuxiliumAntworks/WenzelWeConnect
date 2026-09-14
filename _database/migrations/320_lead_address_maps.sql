-- Leads reference saved customer maps.
CREATE TABLE IF NOT EXISTS lead_address_maps (
    lead_id BIGINT UNSIGNED NOT NULL,
    map_id BIGINT UNSIGNED NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (lead_id, map_id),
    INDEX idx_lead_address_map (map_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
