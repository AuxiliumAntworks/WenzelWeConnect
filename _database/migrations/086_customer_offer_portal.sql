-- v361: Kunden-Angebotsseite / Portal-Einstieg
-- Ziel: Direktlink je Angebot ohne Login, Kundenaktionen und spätere Portal-Login-Basis.

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS public_access_token VARCHAR(96) NULL AFTER customer_note,
    ADD COLUMN IF NOT EXISTS public_access_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER public_access_token,
    ADD COLUMN IF NOT EXISTS public_access_created_at DATETIME NULL AFTER public_access_enabled,
    ADD COLUMN IF NOT EXISTS customer_response_status VARCHAR(40) NULL AFTER public_access_created_at,
    ADD COLUMN IF NOT EXISTS customer_response_reason TEXT NULL AFTER customer_response_status,
    ADD COLUMN IF NOT EXISTS customer_response_at DATETIME NULL AFTER customer_response_reason;

CREATE UNIQUE INDEX IF NOT EXISTS idx_offers_public_access_token ON offers(public_access_token);
CREATE INDEX IF NOT EXISTS idx_offers_customer_response ON offers(customer_response_status, customer_response_at);

CREATE TABLE IF NOT EXISTS offer_customer_actions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id INT UNSIGNED NOT NULL,
    action_type ENUM('accepted','rejected','change_requested') NOT NULL,
    reason TEXT NULL,
    customer_name VARCHAR(180) NULL,
    customer_email VARCHAR(190) NULL,
    ip_address VARCHAR(80) NULL,
    user_agent VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_offer_customer_actions_offer (offer_id),
    INDEX idx_offer_customer_actions_type (action_type),
    CONSTRAINT fk_offer_customer_actions_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_portal_users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_id INT UNSIGNED NOT NULL,
    customer_contact_id INT UNSIGNED NULL,
    email VARCHAR(190) NOT NULL,
    name VARCHAR(180) NULL,
    password_hash VARCHAR(255) NULL,
    invite_token VARCHAR(96) NULL,
    status ENUM('invited','active','disabled') NOT NULL DEFAULT 'invited',
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_customer_portal_users_email (email),
    INDEX idx_customer_portal_users_customer (customer_id),
    INDEX idx_customer_portal_users_contact (customer_contact_id),
    INDEX idx_customer_portal_users_invite (invite_token),
    CONSTRAINT fk_customer_portal_users_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_portal_users_contact FOREIGN KEY (customer_contact_id) REFERENCES customer_contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
