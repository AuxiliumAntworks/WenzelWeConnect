-- Mehrstufige Skontobedingungen je Unternehmen.
-- Das bestehende customers.payment_terms_days bleibt das Netto-Zahlungsziel.

CREATE TABLE IF NOT EXISTS customer_payment_discount_tiers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 10,
    days INT UNSIGNED NOT NULL,
    discount_percent DECIMAL(5,2) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_payment_discount_sort (customer_id, sort_order),
    INDEX idx_customer_payment_discount_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
