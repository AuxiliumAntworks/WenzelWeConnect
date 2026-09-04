CREATE TABLE IF NOT EXISTS customer_price_lists (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    source_offer_id INT UNSIGNED NOT NULL,
    version_no INT UNSIGNED NOT NULL,
    name VARCHAR(255) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
    status VARCHAR(20) NOT NULL DEFAULT 'draft',
    valid_from DATE NULL,
    valid_to DATE NULL,
    created_by INT UNSIGNED NULL,
    activated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    activated_at DATETIME NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_price_list_version (customer_id, version_no),
    KEY idx_customer_price_list_offer (source_offer_id),
    KEY idx_customer_price_list_status (customer_id, status),
    CONSTRAINT fk_customer_price_list_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_price_list_offer FOREIGN KEY (source_offer_id) REFERENCES offers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_price_list_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    price_list_id BIGINT UNSIGNED NOT NULL,
    source_type VARCHAR(40) NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    service_code VARCHAR(120) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    unit_label VARCHAR(80) NULL,
    unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
    currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_customer_price_list_items_list (price_list_id, is_active, sort_order, id),
    CONSTRAINT fk_customer_price_list_items_list FOREIGN KEY (price_list_id) REFERENCES customer_price_lists(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE customer_request_access_tokens
    ADD COLUMN delivery_input_mode VARCHAR(20) NOT NULL DEFAULT 'time_window' AFTER default_stackable,
    ADD COLUMN price_list_id BIGINT UNSIGNED NULL AFTER delivery_input_mode,
    ADD KEY idx_customer_request_access_price_list (price_list_id);

ALTER TABLE public_lead_requests
    ADD COLUMN price_list_id BIGINT UNSIGNED NULL AFTER customer_contact_id,
    ADD COLUMN price_list_version INT UNSIGNED NULL AFTER price_list_id,
    ADD COLUMN selected_service_total DECIMAL(14,2) NULL AFTER price_list_version,
    ADD COLUMN selected_service_currency VARCHAR(3) NULL AFTER selected_service_total;

CREATE TABLE IF NOT EXISTS public_lead_request_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    price_list_id BIGINT UNSIGNED NULL,
    price_list_item_id BIGINT UNSIGNED NULL,
    service_code VARCHAR(120) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
    unit_label VARCHAR(80) NULL,
    unit_price DECIMAL(14,2) NOT NULL DEFAULT 0,
    line_total DECIMAL(14,2) NOT NULL DEFAULT 0,
    currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_public_request_services_request (request_id, sort_order, id),
    CONSTRAINT fk_public_request_services_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS public_lead_request_load_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    package_type VARCHAR(80) NOT NULL,
    custom_label VARCHAR(255) NULL,
    length_cm DECIMAL(12,2) NULL,
    width_cm DECIMAL(12,2) NULL,
    height_cm DECIMAL(12,2) NULL,
    weight_per_colli_kg DECIMAL(12,2) NOT NULL DEFAULT 0,
    total_weight_kg DECIMAL(14,2) NOT NULL DEFAULT 0,
    volume_per_colli_m3 DECIMAL(12,3) NULL,
    total_volume_m3 DECIMAL(14,3) NULL,
    loading_meter DECIMAL(12,3) NULL,
    stackable VARCHAR(20) NOT NULL DEFAULT 'unknown',
    dangerous_goods TINYINT(1) NOT NULL DEFAULT 0,
    un_number VARCHAR(40) NULL,
    goods_description TEXT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_public_request_load_items_request (request_id, sort_order, id),
    CONSTRAINT fk_public_request_load_items_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
