CREATE TABLE IF NOT EXISTS customer_types (
    code VARCHAR(30) NOT NULL PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO customer_types (code,name,sort_order,is_active) VALUES
('company','Unternehmen',10,1),
('association','Verein',20,1),
('private_person','Privatperson',30,1);

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS customer_type_code VARCHAR(30) NULL;
