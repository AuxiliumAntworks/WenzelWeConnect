-- Öffentliche PDF-Zugriffe über den Kundenlink nachvollziehbar protokollieren.
-- Der Zugriff enthält ausschließlich technische Requestdaten; Link-Token,
-- Cookies und Autorisierungsdaten werden bewusst nicht gespeichert.

-- Migration 157 hatte den ENUM später wieder auf eine ältere Teilmenge
-- eingeschränkt. Für den automatischen Übergang muss "downloaded" im
-- tatsächlichen Spaltentyp vorhanden sein. Die Liste entspricht den zentral
-- definierten Standardstatus inklusive Freigabeprozess.
ALTER TABLE offers
    MODIFY COLUMN status ENUM(
        'draft',
        'created',
        'calculation',
        'review',
        'approval_pending',
        'approved',
        'sent',
        'delivered',
        'downloaded',
        'viewed',
        'change_requested',
        'accepted',
        'rejected',
        'expired',
        'cancelled',
        'archived'
    ) NOT NULL DEFAULT 'draft';

CREATE TABLE IF NOT EXISTS offer_public_pdf_access_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id INT UNSIGNED NOT NULL,
    customer_id INT UNSIGNED NULL,
    customer_contact_id INT UNSIGNED NULL,
    client_ip VARCHAR(45) NULL,
    proxy_ip VARCHAR(45) NULL,
    user_agent VARCHAR(1000) NULL,
    accept_language VARCHAR(255) NULL,
    referrer VARCHAR(1000) NULL,
    request_method VARCHAR(10) NOT NULL DEFAULT 'GET',
    request_path VARCHAR(255) NOT NULL DEFAULT '/angebot/download',
    cf_ray VARCHAR(100) NULL,
    cf_country CHAR(2) NULL,
    filename VARCHAR(255) NULL,
    file_size BIGINT UNSIGNED NULL,
    status_before VARCHAR(40) NULL,
    status_after VARCHAR(40) NULL,
    metadata_json JSON NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_offer_pdf_access_offer_time (offer_id, created_at),
    INDEX idx_offer_pdf_access_contact_time (customer_contact_id, created_at),
    INDEX idx_offer_pdf_access_client_ip (client_ip),
    CONSTRAINT fk_offer_pdf_access_offer
        FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_pdf_access_customer
        FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_offer_pdf_access_contact
        FOREIGN KEY (customer_contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
