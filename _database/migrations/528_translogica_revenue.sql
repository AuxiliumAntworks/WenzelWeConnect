-- Migration 528: Translogica-Umsatzimport – Rohdaten und Laufprotokoll
-- Nutzerauftrag 20.11.2026 (Konzept _docs/translogica-umsatz-konzept.md, freigegeben 20.11.2026):
-- Volumen je Kunde aus Translogica, auftragsgenau, täglich 1:00 Uhr, Vollabgleich Sonntag 1:00 Uhr, alle Mandanten;
-- Einlesen je Unternehmen über den Button „Umsätze einlesen“ (Nutzerentscheidung 20.11.2026).
-- Zweck: Translogica-Rohdaten je Auftrag (Auftrag, Sendungen, Touren, Preiskategorien, Belege) unverändert
-- speichern, damit Kundenzuordnung und Kennzahlen jederzeit ohne erneutes Laden neu berechnet werden können.
-- Die abgeleiteten Umsatzbuchungen schreibt der Worker in die bestehende Tabelle revenue_facts (source = translogica).
-- Auswirkung auf Bestandsdaten: keine. Nur neue Tabellen; revenue_facts und alle übrigen Tabellen bleiben unverändert.
-- Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS translogica_revenue_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_type VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    customer_id INT UNSIGNED NULL,
    phase VARCHAR(20) NULL,
    cursor_order_no VARCHAR(30) NULL,
    changed_since DATETIME NULL,
    watermark_at DATETIME NULL,
    read_count INT UNSIGNED NOT NULL DEFAULT 0,
    changed_count INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_count INT UNSIGNED NOT NULL DEFAULT 0,
    removed_count INT UNSIGNED NOT NULL DEFAULT 0,
    derived_count INT UNSIGNED NOT NULL DEFAULT 0,
    unmatched_count INT UNSIGNED NOT NULL DEFAULT 0,
    import_file_id BIGINT UNSIGNED NULL,
    requested_by INT UNSIGNED NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL,
    started_at DATETIME NULL,
    heartbeat_at DATETIME NULL,
    finished_at DATETIME NULL,
    INDEX idx_translogica_revenue_run_status (status, id),
    INDEX idx_translogica_revenue_run_type (run_type, status, finished_at),
    INDEX idx_translogica_revenue_run_customer (customer_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_orders (
    order_id CHAR(36) NOT NULL,
    order_no VARCHAR(30) NOT NULL,
    cfg_company_id CHAR(36) NOT NULL,
    tenant_id INT UNSIGNED NULL,
    customer_address_id CHAR(36) NULL,
    customer_no VARCHAR(40) NULL,
    customer_name VARCHAR(255) NULL,
    billing_address_id CHAR(36) NULL,
    billing_customer_no VARCHAR(40) NULL,
    order_date DATETIME NULL,
    first_loading_at DATETIME NULL,
    is_canceled TINYINT(1) NOT NULL DEFAULT 0,
    is_cleared TINYINT(1) NOT NULL DEFAULT 0,
    order_value_eur DECIMAL(18,4) NOT NULL DEFAULT 0,
    team VARCHAR(190) NULL,
    dispatcher VARCHAR(190) NULL,
    tl_updated_at DATETIME NULL,
    content_hash CHAR(64) NOT NULL,
    seen_run_id BIGINT UNSIGNED NULL,
    synced_at DATETIME NOT NULL,
    removed_at DATETIME NULL,
    derived_at DATETIME NULL,
    PRIMARY KEY (order_id),
    UNIQUE KEY uq_translogica_order_no (order_no),
    INDEX idx_translogica_order_tenant_loading (tenant_id, first_loading_at),
    INDEX idx_translogica_order_customer (customer_address_id),
    INDEX idx_translogica_order_synced (removed_at, synced_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_order_sendings (
    sending_id CHAR(36) NOT NULL,
    order_id CHAR(36) NOT NULL,
    sending_type SMALLINT NOT NULL DEFAULT 0,
    parent_sending_id CHAR(36) NULL,
    tour_id CHAR(36) NULL,
    cost_eur DECIMAL(18,4) NOT NULL DEFAULT 0,
    price_eur DECIMAL(18,4) NOT NULL DEFAULT 0,
    km_toll INT NOT NULL DEFAULT 0,
    km_free INT NOT NULL DEFAULT 0,
    weight_kg DECIMAL(18,3) NOT NULL DEFAULT 0,
    quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
    unit VARCHAR(200) NULL,
    loading_meter DECIMAL(18,4) NOT NULL DEFAULT 0,
    loading_country VARCHAR(3) NULL,
    loading_zip VARCHAR(20) NULL,
    loading_city VARCHAR(120) NULL,
    unloading_country VARCHAR(3) NULL,
    unloading_zip VARCHAR(20) NULL,
    unloading_city VARCHAR(120) NULL,
    seq_order SMALLINT NULL,
    seq_loading SMALLINT NULL,
    seq_unloading SMALLINT NULL,
    PRIMARY KEY (sending_id),
    INDEX idx_translogica_sending_order (order_id),
    INDEX idx_translogica_sending_tour (tour_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_order_tours (
    tour_id CHAR(36) NOT NULL,
    tour_no VARCHAR(30) NULL,
    cfg_company_id CHAR(36) NULL,
    km_full INT NOT NULL DEFAULT 0,
    km_empty INT NOT NULL DEFAULT 0,
    km_total INT NOT NULL DEFAULT 0,
    sending_count INT UNSIGNED NOT NULL DEFAULT 0,
    sending_km INT NOT NULL DEFAULT 0,
    synced_at DATETIME NOT NULL,
    PRIMARY KEY (tour_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_order_prices (
    order_id CHAR(36) NOT NULL,
    category_id CHAR(36) NOT NULL,
    category_title VARCHAR(190) NULL,
    amount_eur DECIMAL(18,4) NOT NULL DEFAULT 0,
    position_count INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (order_id, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS translogica_order_documents (
    order_id CHAR(36) NOT NULL,
    document_id CHAR(36) NOT NULL,
    document_no VARCHAR(50) NOT NULL,
    document_type SMALLINT NOT NULL,
    document_date DATE NULL,
    amount_eur DECIMAL(18,4) NOT NULL DEFAULT 0 COMMENT 'Summe der Preispositionen wie in Translogica gespeichert (ohne Vorzeichen der Belegart)',
    PRIMARY KEY (order_id, document_id),
    INDEX idx_translogica_document_no (document_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
