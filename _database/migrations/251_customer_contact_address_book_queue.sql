CREATE TABLE IF NOT EXISTS customer_contact_address_book_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_contact_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    available_at DATETIME NOT NULL,
    locked_at DATETIME NULL,
    last_error TEXT NULL,
    finished_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contact_address_book_queue_target (customer_contact_id,user_id),
    KEY idx_contact_address_book_queue_due (status,available_at),
    KEY idx_contact_address_book_queue_user (user_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
