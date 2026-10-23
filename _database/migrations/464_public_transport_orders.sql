-- Additive: old request/order records and open forms are unchanged.
CREATE TABLE IF NOT EXISTS public_transport_orders (
 request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 submission_hash CHAR(64) NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 access_id BIGINT UNSIGNED NOT NULL,
 notes_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 UNIQUE KEY uq_transport_submission (submission_hash),
 CONSTRAINT fk_transport_request FOREIGN KEY (request_id) REFERENCES public_lead_requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS public_transport_order_parts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 request_id BIGINT UNSIGNED NOT NULL,
 position_no SMALLINT UNSIGNED NOT NULL,
 fields_json LONGTEXT NOT NULL,
 notes_json LONGTEXT NOT NULL,
 extracted_json LONGTEXT NOT NULL,
 order_document_id BIGINT UNSIGNED NOT NULL,
 delivery_document_id BIGINT UNSIGNED NOT NULL,
 UNIQUE KEY uq_transport_position (request_id,position_no),
 CONSTRAINT fk_transport_order_parts FOREIGN KEY (request_id) REFERENCES public_transport_orders(request_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
