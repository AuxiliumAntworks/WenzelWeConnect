-- Explicit recipient confirmation; message exchange never changes completion.
CREATE TABLE IF NOT EXISTS spot_price_request_conversation_completion (
    request_id INT UNSIGNED NOT NULL PRIMARY KEY,
    completed_by INT UNSIGNED NOT NULL,
    completed_by_name VARCHAR(255) NOT NULL,
    completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_message_id INT UNSIGNED NOT NULL,
    CONSTRAINT fk_spot_conversation_completion_request FOREIGN KEY (request_id)
        REFERENCES spot_price_requests (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
