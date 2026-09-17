CREATE TABLE IF NOT EXISTS tender_categories (
    code VARCHAR(30) NOT NULL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO tender_categories (code,name,sort_order,is_active) VALUES
('annual','Jahresausschreibungen',10,1),
('project','Projektausschreibungen',20,1),
('spot','Spot-Ausschreibung',30,1);
