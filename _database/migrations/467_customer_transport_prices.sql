-- Separate operational values; submitted customer orders and PDFs remain immutable.
CREATE TABLE IF NOT EXISTS customer_transport_prices (
 request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 internal_order_number VARCHAR(120) NOT NULL DEFAULT '',
 price_eur DECIMAL(12,2) NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL,
 CONSTRAINT fk_customer_transport_price_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
