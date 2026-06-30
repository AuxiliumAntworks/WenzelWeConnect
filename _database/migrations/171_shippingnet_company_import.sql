-- v1388 Shipping.net-Firmenimport aus OrgUnits.csv mit UID-Prüfung und Importbericht.
-- Fachlogik:
--   * nur VATID nicht NULL/leer, IsCustomer=1 und Active=1
--   * UID ist im WeConnect-Kundenstamm eindeutig
--   * mehrere OrgUnits derselben UID werden zu einem Unternehmen zusammengeführt
--   * BusinessPartnerNumber = Shipping.net-Kundennummer
--   * ID = Shipping.net-OrgUnit-/Adressreferenz

CREATE TABLE IF NOT EXISTS company_import_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(30) NOT NULL DEFAULT 'shippingnet',
    original_filename VARCHAR(255) NOT NULL,
    stored_path VARCHAR(700) NULL,
    archive_path VARCHAR(700) NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256 CHAR(64) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'queued',
    header_json LONGTEXT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    eligible_rows INT UNSIGNED NOT NULL DEFAULT 0,
    created_customers INT UNSIGNED NOT NULL DEFAULT 0,
    updated_customers INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_customers INT UNSIGNED NOT NULL DEFAULT 0,
    created_addresses INT UNSIGNED NOT NULL DEFAULT 0,
    updated_addresses INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_addresses INT UNSIGNED NOT NULL DEFAULT 0,
    created_mappings INT UNSIGNED NOT NULL DEFAULT 0,
    updated_mappings INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_mappings INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_rows INT UNSIGNED NOT NULL DEFAULT 0,
    warning_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_rows INT UNSIGNED NOT NULL DEFAULT 0,
    uid_valid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    uid_invalid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    uid_unverified_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_reference VARCHAR(100) NULL,
    error_message TEXT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    imported_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_company_import_sha256 (sha256),
    INDEX idx_company_import_status (status, created_at),
    INDEX idx_company_import_source (source, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS company_import_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_file_id BIGINT UNSIGNED NOT NULL,
    source_row_number INT UNSIGNED NOT NULL,
    source_orgunit_id VARCHAR(100) NULL,
    source_customer_number VARCHAR(100) NULL,
    source_name VARCHAR(255) NULL,
    uid_number VARCHAR(64) NULL,
    uid_status VARCHAR(30) NOT NULL DEFAULT 'not_checked',
    customer_id INT UNSIGNED NULL,
    customer_address_id INT UNSIGNED NULL,
    result_status VARCHAR(30) NOT NULL,
    action_code VARCHAR(100) NULL,
    message TEXT NULL,
    source_modified_at DATETIME NULL,
    row_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_company_import_rows_file (import_file_id, source_row_number),
    INDEX idx_company_import_rows_status (import_file_id, result_status),
    INDEX idx_company_import_rows_uid (uid_number),
    INDEX idx_company_import_rows_orgunit (source_orgunit_id),
    INDEX idx_company_import_rows_customer (customer_id),
    CONSTRAINT fk_company_import_rows_file FOREIGN KEY (import_file_id) REFERENCES company_import_files(id) ON DELETE CASCADE,
    CONSTRAINT fk_company_import_rows_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
    CONSTRAINT fk_company_import_rows_address FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shippingnet_orgunit_state (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    external_orgunit_id VARCHAR(100) NOT NULL,
    business_partner_number VARCHAR(100) NOT NULL,
    uid_normalized VARCHAR(64) NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    customer_address_id INT UNSIGNED NULL,
    source_hash CHAR(64) NOT NULL,
    source_modified_at DATETIME NULL,
    source_snapshot_json LONGTEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_import_file_id BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_shippingnet_orgunit_id (external_orgunit_id),
    INDEX idx_shippingnet_orgunit_bp (business_partner_number),
    INDEX idx_shippingnet_orgunit_uid (uid_normalized),
    INDEX idx_shippingnet_orgunit_customer (customer_id, customer_address_id),
    CONSTRAINT fk_shippingnet_orgunit_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_shippingnet_orgunit_address FOREIGN KEY (customer_address_id) REFERENCES customer_addresses(id) ON DELETE SET NULL,
    CONSTRAINT fk_shippingnet_orgunit_import FOREIGN KEY (last_import_file_id) REFERENCES company_import_files(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Umsatzprofil für die neue Shipping.net-Datei Shipments.csv.
-- BusinessPartnerNumber ist die Shipping.net-Kundennummer und damit der Umsatzschlüssel.
-- CustomerID ist die OrgUnit-/Adressreferenz und bleibt eine zusätzliche Prüfinformation.
INSERT INTO revenue_import_profiles (
    name, source_mode, fixed_source, version_no, filename_pattern, delimiter_char,
    enclosure_char, escape_char, encoding_name, has_header, parser_mode,
    tail_field_count, tail_headers_json, mapping_json, required_fields_json,
    detection_json, is_active, created_at, updated_at
) VALUES (
    'Shipping.net Shipments-Export',
    'fixed', 'shippingnet', 1,
    '^Shipments(?:[_ -].*)?\\.csv$',
    ';', '"', '\\', 'UTF-8', 1, 'header',
    NULL, '[]',
    '{"external_revenue_id":"KEY","source_customer_number":"BusinessPartnerNumber","external_address_id_shippingnet":"CustomerID","source_team":"Team","period_month":"YearMonth","revenue":"SalesTotal","costs":"CostTotal","contribution_margin":"ContributionMargin","contribution_margin_percent":"ContributionMarginPercent"}',
    '["source","external_revenue_id","source_customer_number","period_month","revenue","costs","contribution_margin"]',
    '{"required_headers":["KEY","BusinessPartnerNumber","CustomerID","YearMonth","SalesTotal","CostTotal","ContributionMargin"],"any_headers":["ContributionMarginPercent","Team"],"priority":300,"max_error_ratio":0.01}',
    1, NOW(), NOW()
)
ON DUPLICATE KEY UPDATE
    source_mode=VALUES(source_mode),
    fixed_source=VALUES(fixed_source),
    filename_pattern=VALUES(filename_pattern),
    delimiter_char=VALUES(delimiter_char),
    enclosure_char=VALUES(enclosure_char),
    escape_char=VALUES(escape_char),
    encoding_name=VALUES(encoding_name),
    has_header=VALUES(has_header),
    parser_mode=VALUES(parser_mode),
    tail_field_count=VALUES(tail_field_count),
    tail_headers_json=VALUES(tail_headers_json),
    mapping_json=VALUES(mapping_json),
    required_fields_json=VALUES(required_fields_json),
    detection_json=VALUES(detection_json),
    is_active=1,
    updated_at=NOW();
