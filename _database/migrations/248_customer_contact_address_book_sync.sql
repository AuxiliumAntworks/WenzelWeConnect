CREATE TABLE IF NOT EXISTS customer_contact_address_book_sync (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_contact_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    connection_id BIGINT UNSIGNED NOT NULL,
    graph_contact_id VARCHAR(255) NOT NULL DEFAULT '',
    payload_hash CHAR(64) NOT NULL DEFAULT '',
    last_status VARCHAR(30) NOT NULL DEFAULT 'never',
    last_error TEXT NULL,
    last_attempt_at DATETIME NULL,
    synced_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contact_address_book_target (customer_contact_id,user_id,connection_id),
    KEY idx_contact_address_book_user (user_id,synced_at),
    KEY idx_contact_address_book_connection (connection_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
