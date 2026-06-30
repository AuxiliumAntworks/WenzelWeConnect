-- v540: UID-Prüfprotokoll je Kunde

CREATE TABLE IF NOT EXISTS customer_vat_checks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    uid_input VARCHAR(64) NOT NULL,
    uid_checked VARCHAR(64) NULL,
    country_code CHAR(2) NULL,
    vat_number VARCHAR(40) NULL,
    is_valid TINYINT(1) NOT NULL DEFAULT 0,
    check_ok TINYINT(1) NOT NULL DEFAULT 0,
    message VARCHAR(255) NULL,
    vies_name VARCHAR(255) NULL,
    vies_address TEXT NULL,
    request_date VARCHAR(32) NULL,
    checked_by INT UNSIGNED NULL,
    checked_at DATETIME NOT NULL,
    raw_json MEDIUMTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_customer_vat_checks_customer (customer_id),
    INDEX idx_customer_vat_checks_checked_at (checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
