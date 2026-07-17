-- Mehrere Kunden-Ansprechpartner je Angebot.
-- offers.customer_contact_id bleibt als rückwärtskompatibler Hauptansprechpartner bestehen.

CREATE TABLE IF NOT EXISTS offer_customer_contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    customer_contact_id INT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    receive_email TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_offer_customer_contact (offer_id, customer_contact_id),
    KEY idx_offer_customer_contacts_offer (offer_id, is_primary, sort_order),
    KEY idx_offer_customer_contacts_contact (customer_contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_customer_contacts
    (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at)
SELECT o.id, o.customer_contact_id, 1, 1, 10, NOW(), NOW()
FROM offers o
WHERE o.customer_contact_id IS NOT NULL
  AND o.customer_contact_id > 0;
