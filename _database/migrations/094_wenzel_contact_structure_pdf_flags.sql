CREATE TABLE IF NOT EXISTS wenzel_contact_areas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_wenzel_contact_areas_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wenzel_contact_roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL,
    name VARCHAR(150) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_wenzel_contact_roles_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wenzel_contact_areas (name, sort_order, is_active, created_at, updated_at) VALUES
('Stückgut', 10, 1, NOW(), NOW()),
('Schiene', 20, 1, NOW(), NOW()),
('Straße', 30, 1, NOW(), NOW()),
('Seefracht', 40, 1, NOW(), NOW()),
('Intermodal', 50, 1, NOW(), NOW());

INSERT IGNORE INTO wenzel_contact_roles (code, name, sort_order, is_active, created_at, updated_at) VALUES
('processor', 'Innendienst', 10, 1, NOW(), NOW()),
('sales', 'Außendienst', 20, 1, NOW(), NOW()),
('department_head', 'Bereichsleitung', 30, 1, NOW(), NOW()),
('management', 'Geschäftsführung', 40, 1, NOW(), NOW());

ALTER TABLE wenzel_contacts
    ADD COLUMN IF NOT EXISTS area_id INT UNSIGNED NULL AFTER department_id,
    ADD COLUMN IF NOT EXISTS role_id INT UNSIGNED NULL AFTER area_id,
    ADD COLUMN IF NOT EXISTS function_title VARCHAR(180) NULL AFTER role_title,
    ADD COLUMN IF NOT EXISTS show_on_pdf_default TINYINT(1) NOT NULL DEFAULT 1 AFTER function_title,
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_area (area_id),
    ADD INDEX IF NOT EXISTS idx_wenzel_contacts_role (role_id);

UPDATE wenzel_contacts wc
LEFT JOIN wenzel_contact_roles r_processor ON r_processor.code='processor'
LEFT JOIN wenzel_contact_roles r_sales ON r_sales.code='sales'
SET wc.role_id = CASE
    WHEN wc.role_id IS NOT NULL THEN wc.role_id
    WHEN wc.is_processor=1 THEN r_processor.id
    WHEN wc.is_sales=1 THEN r_sales.id
    ELSE wc.role_id
END;

UPDATE wenzel_contacts
SET function_title = COALESCE(NULLIF(function_title,''), role_title)
WHERE function_title IS NULL OR function_title='';

ALTER TABLE offer_contact_assignments
    ADD COLUMN IF NOT EXISTS show_on_pdf TINYINT(1) NOT NULL DEFAULT 1 AFTER show_on_offer;

UPDATE offer_contact_assignments SET show_on_pdf = show_on_offer WHERE show_on_pdf IS NULL;
