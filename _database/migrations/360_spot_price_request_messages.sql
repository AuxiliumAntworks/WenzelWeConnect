-- Internal conversation for each price request; removed with its parent request.
CREATE TABLE IF NOT EXISTS spot_price_request_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    author_name VARCHAR(255) NOT NULL,
    message_text TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spot_message_request (request_id, created_at, id),
    CONSTRAINT fk_spot_message_request FOREIGN KEY (request_id)
        REFERENCES spot_price_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
