-- Fixed, reviewed railway legs and their ordered connections. Existing offer snapshots remain untouched.
CREATE TABLE IF NOT EXISTS offer_intermodal_rail_segments (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(190) NOT NULL,
 from_terminal_id INT UNSIGNED NOT NULL,
 to_terminal_id INT UNSIGNED NOT NULL,
 geometry_json LONGTEXT NOT NULL,
 source_note VARCHAR(500) NOT NULL DEFAULT '',
 is_verified TINYINT(1) NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_intermodal_segment_terminals (from_terminal_id,to_terminal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS offer_intermodal_connections (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(190) NOT NULL,
 segment_ids_json TEXT NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
