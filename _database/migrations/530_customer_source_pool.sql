-- Migration 530: Adresspool „Systemadressen“ und „Systemansprechpartner“
-- Nutzerauftrag 21.11.2026 (Konzept _docs/adresspool-konzept.md, Entscheidungen 1–24, alle Mandanten):
-- WeConnect führt den Adressstamm. Adressen und Ansprechpartner aus Translogica (später auch Shipping.net) werden je
-- WeConnect-Unternehmen gespiegelt und nur zugeordnet; kein Import überschreibt Stammdaten. Umsätze werden über den
-- Pooleintrag dem Unternehmen zugeordnet, auch wenn die Adresse nicht in den Stamm übernommen wurde.
-- Zweck: Spiegeltabellen für Quelladressen und Quell-Ansprechpartner sowie ein Laufprotokoll des täglichen Spiegelns.
-- Auswirkung auf Bestandsdaten: keine. Nur neue Tabellen; customers, customer_addresses, customer_contacts und
-- customer_external_ids bleiben unverändert.
-- Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS customer_source_addresses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    source_address_id VARCHAR(190) NOT NULL,
    source_customer_number VARCHAR(100) NULL,
    name1 VARCHAR(255) NULL,
    name2 VARCHAR(255) NULL,
    street VARCHAR(255) NULL,
    zip VARCHAR(20) NULL,
    city VARCHAR(150) NULL,
    country_code CHAR(2) NULL,
    uid_number VARCHAR(50) NULL,
    uid_key VARCHAR(50) NULL,
    match_code VARCHAR(100) NULL,
    allocation_type TINYINT UNSIGNED NULL,
    is_fibu_address TINYINT(1) NOT NULL DEFAULT 0,
    is_billed TINYINT(1) NOT NULL DEFAULT 0,
    is_order_customer TINYINT(1) NOT NULL DEFAULT 0,
    invoice_count INT UNSIGNED NOT NULL DEFAULT 0,
    last_invoice_date DATE NULL,
    order_count INT UNSIGNED NOT NULL DEFAULT 0,
    payment_json TEXT NULL,
    customer_id INT UNSIGNED NULL,
    assignment_source VARCHAR(20) NULL,
    assignment_note VARCHAR(255) NULL,
    customer_address_id INT UNSIGNED NULL,
    content_hash CHAR(64) NOT NULL,
    source_changed_at DATETIME NULL,
    first_seen_at DATETIME NOT NULL,
    seen_at DATETIME NOT NULL,
    missing_since DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_source_address (source, tenant_id, source_address_id),
    KEY idx_customer_source_address_customer (customer_id, source),
    KEY idx_customer_source_address_id (source_address_id),
    KEY idx_customer_source_address_uid (uid_key),
    KEY idx_customer_source_address_assignment (source, assignment_source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_source_contacts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    source_contact_id VARCHAR(190) NOT NULL,
    source_address_id VARCHAR(190) NOT NULL,
    customer_id INT UNSIGNED NULL,
    salutation VARCHAR(50) NULL,
    title VARCHAR(100) NULL,
    first_name VARCHAR(150) NULL,
    last_name VARCHAR(150) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(100) NULL,
    mobile VARCHAR(100) NULL,
    phone_private VARCHAR(100) NULL,
    responsible_for VARCHAR(255) NULL,
    language_culture VARCHAR(20) NULL,
    flags_json VARCHAR(500) NULL,
    customer_contact_id INT UNSIGNED NULL,
    content_hash CHAR(64) NOT NULL,
    source_changed_at DATETIME NULL,
    first_seen_at DATETIME NOT NULL,
    seen_at DATETIME NOT NULL,
    missing_since DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_source_contact (source, source_contact_id),
    KEY idx_customer_source_contact_customer (customer_id, source),
    KEY idx_customer_source_contact_address (source_address_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_source_pool_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    status VARCHAR(20) NOT NULL,
    counts_json TEXT NULL,
    error_message TEXT NULL,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    KEY idx_customer_source_pool_run (source, status, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
