-- v1268: Tagespreis-Preisanfragen für freight.spot / Disposition

CREATE TABLE IF NOT EXISTS spot_price_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    block_instance_id INT UNSIGNED NOT NULL,
    request_type VARCHAR(20) NOT NULL DEFAULT 'ltl',
    status_code VARCHAR(40) NOT NULL DEFAULT 'submitted',
    title VARCHAR(255) NOT NULL DEFAULT '',
    data_json LONGTEXT NULL,
    dispatcher_note TEXT NULL,
    dispatcher_price VARCHAR(120) NULL,
    locked_by INT UNSIGNED NULL,
    locked_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    responded_by INT UNSIGNED NULL,
    responded_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    INDEX idx_spot_price_offer (offer_id),
    INDEX idx_spot_price_block (block_instance_id),
    INDEX idx_spot_price_status (status_code),
    INDEX idx_spot_price_lock (locked_by, locked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS spot_price_request_dispatchers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    mail_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    mail_error TEXT NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_spot_request_dispatcher (request_id, user_id),
    INDEX idx_spot_dispatcher_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO roles (name, code, description, is_system, created_at, updated_at)
SELECT 'Disponent', 'dispatcher', 'Disposition: Bearbeitung von Tagespreis-Preisanfragen aus Angeboten.', 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM roles WHERE code='dispatcher' OR name='Disponent');
