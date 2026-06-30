-- v1366 Umsatz- und Deckungsbeitragsmodul
-- Quellenneutrale Importarchitektur für Shipping.net und Translogica.

CREATE TABLE IF NOT EXISTS customer_external_ids (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    external_address_id VARCHAR(190) NULL,
    customer_id INT UNSIGNED NOT NULL,
    customer_address_id INT UNSIGNED NULL,
    source_customer_number VARCHAR(100) NULL,
    source_customer_name VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    valid_from DATE NULL,
    valid_until DATE NULL,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_external_source_address (source, external_address_id),
    INDEX idx_customer_external_customer (customer_id, customer_address_id),
    INDEX idx_customer_external_source_customer (source, source_customer_number),
    CONSTRAINT fk_customer_external_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_external_address FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revenue_import_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(190) NOT NULL,
    source_mode VARCHAR(30) NOT NULL DEFAULT 'column',
    fixed_source VARCHAR(30) NULL,
    version_no INT UNSIGNED NOT NULL DEFAULT 1,
    filename_pattern VARCHAR(255) NULL,
    delimiter_char VARCHAR(10) NULL,
    enclosure_char VARCHAR(10) NOT NULL DEFAULT '"',
    escape_char VARCHAR(10) NOT NULL DEFAULT '\\',
    encoding_name VARCHAR(40) NOT NULL DEFAULT 'auto',
    has_header TINYINT(1) NOT NULL DEFAULT 1,
    parser_mode VARCHAR(30) NOT NULL DEFAULT 'header',
    tail_field_count INT UNSIGNED NULL,
    tail_headers_json LONGTEXT NULL,
    mapping_json LONGTEXT NOT NULL,
    required_fields_json LONGTEXT NULL,
    detection_json LONGTEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_revenue_profile_name_version (name, version_no),
    INDEX idx_revenue_profile_active (is_active, source_mode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revenue_import_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    profile_id INT UNSIGNED NULL,
    profile_version INT UNSIGNED NULL,
    detected_source VARCHAR(30) NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_path VARCHAR(700) NULL,
    archive_path VARCHAR(700) NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256 CHAR(64) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'queued',
    header_json LONGTEXT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    inserted_rows INT UNSIGNED NOT NULL DEFAULT 0,
    updated_rows INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_rows INT UNSIGNED NOT NULL DEFAULT 0,
    unmatched_rows INT UNSIGNED NOT NULL DEFAULT 0,
    warning_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_reference VARCHAR(80) NULL,
    error_message TEXT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    imported_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_revenue_import_sha256 (sha256),
    INDEX idx_revenue_import_status (status, created_at),
    INDEX idx_revenue_import_profile (profile_id, created_at),
    CONSTRAINT fk_revenue_import_profile FOREIGN KEY (profile_id) REFERENCES revenue_import_profiles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revenue_facts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL,
    external_revenue_id VARCHAR(500) NOT NULL,
    external_address_id VARCHAR(190) NOT NULL,
    source_customer_number VARCHAR(100) NULL,
    source_customer_name VARCHAR(255) NULL,
    source_team VARCHAR(190) NULL,
    source_dispatcher VARCHAR(190) NULL,
    period_month DATE NOT NULL,
    service_date DATE NULL,
    calendar_week TINYINT UNSIGNED NULL,
    currency_code CHAR(3) NOT NULL DEFAULT 'EUR',
    revenue DECIMAL(18,4) NOT NULL DEFAULT 0,
    costs DECIMAL(18,4) NOT NULL DEFAULT 0,
    contribution_margin DECIMAL(18,4) NOT NULL DEFAULT 0,
    contribution_margin_percent_imported DECIMAL(12,6) NULL,
    contribution_margin_calculated DECIMAL(18,4) NOT NULL DEFAULT 0,
    customer_external_id BIGINT UNSIGNED NULL,
    customer_id INT UNSIGNED NULL,
    customer_address_id INT UNSIGNED NULL,
    import_file_id BIGINT UNSIGNED NOT NULL,
    source_updated_at DATETIME NULL,
    row_hash CHAR(64) NOT NULL,
    quality_flags_json LONGTEXT NULL,
    raw_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_revenue_fact_source_id (source, external_revenue_id),
    INDEX idx_revenue_fact_period (period_month, source),
    INDEX idx_revenue_fact_service_date (service_date, source),
    INDEX idx_revenue_fact_calendar_week (calendar_week, period_month),
    INDEX idx_revenue_fact_customer (customer_id, period_month),
    INDEX idx_revenue_fact_address (customer_address_id, period_month),
    INDEX idx_revenue_fact_external_address (source, external_address_id),
    INDEX idx_revenue_fact_team (source_team, period_month),
    INDEX idx_revenue_fact_dispatcher (source_dispatcher, period_month),
    INDEX idx_revenue_fact_import (import_file_id),
    CONSTRAINT fk_revenue_fact_external FOREIGN KEY (customer_external_id) REFERENCES customer_external_ids(id) ON DELETE SET NULL,
    CONSTRAINT fk_revenue_fact_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_revenue_fact_address FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL,
    CONSTRAINT fk_revenue_fact_import FOREIGN KEY (import_file_id) REFERENCES revenue_import_files(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS revenue_import_errors (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_file_id BIGINT UNSIGNED NOT NULL,
    source_row_number INT UNSIGNED NULL,
    error_code VARCHAR(80) NOT NULL,
    error_message TEXT NOT NULL,
    row_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_revenue_import_error_file (import_file_id, source_row_number),
    CONSTRAINT fk_revenue_import_error_file FOREIGN KEY (import_file_id) REFERENCES revenue_import_files(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code, name, description, category, created_at, updated_at) VALUES
('revenue.view', 'Umsätze und Deckungsbeiträge sehen', 'Umsatz-, Kosten- und Deckungsbeitragsauswertungen einschließlich Einzelbuchungen anzeigen.', 'revenue', NOW(), NOW()),
('revenue.manage', 'Umsatzzuordnungen verwalten', 'Externe Shipping.net-/Translogica-Nummern Kunden und Adressen zuordnen.', 'revenue', NOW(), NOW()),
('revenue.import', 'Umsatzimporte verwalten', 'Importprofile, Importläufe und automatische CSV-Verarbeitung verwalten.', 'revenue', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name), description=VALUES(description), category=VALUES(category), updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code IN ('revenue.view','revenue.manage','revenue.import') WHERE r.code IN ('superadmin','admin');

-- Bestehende einzelne SN-/TL-Systemnummern als Kundennummern übernehmen.
-- Eine externe Adressnummer darf daraus nicht abgeleitet werden, da sie für den Umsatzabgleich ein eigener Schlüssel ist.
INSERT IGNORE INTO customer_external_ids (
    source, external_address_id, customer_id, customer_address_id,
    source_customer_number, source_customer_name, is_active,
    created_by, updated_by, created_at, updated_at
)
SELECT
    CASE WHEN UPPER(csn.system_code)='SN' THEN 'shippingnet' ELSE 'translogica' END,
    NULL,
    csn.customer_id,
    NULL,
    csn.customer_number,
    c.name,
    1,
    csn.created_by,
    csn.updated_by,
    COALESCE(csn.created_at,NOW()),
    COALESCE(csn.updated_at,NOW())
FROM customer_system_numbers csn
JOIN customers c ON c.id=csn.customer_id
JOIN (
    SELECT UPPER(system_code) AS system_code, TRIM(customer_number) AS customer_number
    FROM customer_system_numbers
    WHERE UPPER(system_code) IN ('SN','TL') AND TRIM(customer_number)<>''
    GROUP BY UPPER(system_code), TRIM(customer_number)
    HAVING COUNT(*)=1
) unique_numbers ON unique_numbers.system_code=UPPER(csn.system_code) AND unique_numbers.customer_number=TRIM(csn.customer_number)
WHERE UPPER(csn.system_code) IN ('SN','TL') AND TRIM(csn.customer_number)<>'';

-- Profil für die vorliegende kombinierte Datei mit fehleranfälligen Binärfeldern am Zeilenanfang.
INSERT INTO revenue_import_profiles (
    name, source_mode, fixed_source, version_no, filename_pattern, delimiter_char,
    enclosure_char, escape_char, encoding_name, has_header, parser_mode,
    tail_field_count, tail_headers_json, mapping_json, required_fields_json,
    detection_json, is_active, created_at, updated_at
) VALUES (
    'Kombinierter Umsatzexport Shipping.net / Translogica',
    'column', NULL, 1, '^S_UMSATZ.*\\.csv$', ',', '"', '\\', 'auto', 1, 'tail', 14,
    '["S_DISPATCHER","S_CONTRIBUTIONMARGIN","S_TOTAL_COSTS","S_TOTAL_SALES","S_CONTRIBUTIONMARGIN_PERCENT","S_TEAM","S_DATE","S_CUSTOMERNO","S_KUNDE","S_UMSATZ_ID","S_ID_TRANSLOGICA_ADR","S_SOURCE","S_ID_SHIPPINGNET_ADR","S_DATEMONTH"]',
    '{"source":"S_SOURCE","external_revenue_id":"S_UMSATZ_ID","external_address_id_shippingnet":"S_ID_SHIPPINGNET_ADR","external_address_id_translogica":"S_ID_TRANSLOGICA_ADR","source_customer_number":"S_CUSTOMERNO","source_customer_name":"S_KUNDE","source_team":"S_TEAM","source_dispatcher":"S_DISPATCHER","period_month":"S_DATE","revenue":"S_TOTAL_SALES","costs":"S_TOTAL_COSTS","contribution_margin":"S_CONTRIBUTIONMARGIN","contribution_margin_percent":"S_CONTRIBUTIONMARGIN_PERCENT"}',
    '["source","external_revenue_id","external_address_id","period_month","revenue","costs","contribution_margin"]',
    '{"required_headers":["S_SOURCE","S_UMSATZ_ID","S_DATE","S_TOTAL_SALES","S_TOTAL_COSTS","S_CONTRIBUTIONMARGIN"],"any_headers":["S_ID_SHIPPINGNET_ADR","S_ID_TRANSLOGICA_ADR"],"priority":100}',
    1, NOW(), NOW()
)
ON DUPLICATE KEY UPDATE updated_at=NOW();
