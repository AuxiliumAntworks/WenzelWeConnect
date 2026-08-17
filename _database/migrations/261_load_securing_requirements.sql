ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS load_securing_requirements MEDIUMTEXT NULL;

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS load_securing_mode VARCHAR(20) NOT NULL DEFAULT 'customer',
    ADD COLUMN IF NOT EXISTS load_securing_requirements MEDIUMTEXT NULL,
    ADD COLUMN IF NOT EXISTS show_load_securing TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS customer_load_securing_images (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_customer_load_securing_images_customer (customer_id, sort_order, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
