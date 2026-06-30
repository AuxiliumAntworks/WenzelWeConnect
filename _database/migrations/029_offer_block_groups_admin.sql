CREATE TABLE IF NOT EXISTS offer_block_groups (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    default_number_prefix VARCHAR(20) NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE offer_block_groups
    ADD COLUMN IF NOT EXISTS default_number_prefix VARCHAR(20) NULL AFTER description,
    ADD COLUMN IF NOT EXISTS sort_order INT UNSIGNED NOT NULL DEFAULT 100 AFTER default_number_prefix,
    ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order,
    ADD COLUMN IF NOT EXISTS created_at DATETIME NULL AFTER is_active,
    ADD COLUMN IF NOT EXISTS updated_at DATETIME NULL AFTER created_at;

UPDATE offer_block_groups SET created_at = NOW() WHERE created_at IS NULL;
UPDATE offer_block_groups SET updated_at = NOW() WHERE updated_at IS NULL;

INSERT IGNORE INTO offer_block_groups (code, name, description, default_number_prefix, sort_order, is_active, created_at, updated_at) VALUES
('cover', 'Deckblatt', 'Seite 1: Kunde, Titel, Adresse, Kundenlogo', '1', 100, 1, NOW(), NOW()),
('intro', 'Einleitung', 'Seite 2: Einleitung und Unterschriften', '2', 200, 1, NOW(), NOW()),
('freight', 'Frachtkosten', 'Frachtkosten und Tarifmatrizen', '3', 300, 1, NOW(), NOW()),
('surcharges', 'Zuschläge', 'Maut, Treibstoff, SVS, Gefahrgut, Zusatzleistungen', '4', 400, 1, NOW(), NOW()),
('terms', 'Bedingungen & Hinweise', 'Gültigkeit, Hinweise, Offert- und Übernahmebedingungen', '5', 500, 1, NOW(), NOW());
