-- v1389 Finaler automatischer Shipping.net-Firmenimport aus OrgUnits.csv (idempotente Schema-Prüfung ohne #1060)
-- Verbindliche Regeln:
--   * automatischer Import nur bei vorhandener UID, IsCustomer=1 und Active=1
--   * Unternehmen ohne UID werden ausschließlich protokolliert und niemals angelegt
--   * UID ist der Unternehmensschlüssel; mehrere OrgUnits derselben UID werden konsolidiert
--   * weitere SN-Kundennummern erzeugen Projektadressen mit den Daten der Hauptadresse
--   * BusinessPartnerNumber = SN-Kundennummer/Umsatzschlüssel
--   * ID = informative Shipping.net-OrgUnit-/Adressnummer

CREATE TABLE IF NOT EXISTS shippingnet_company_import_files (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    original_filename VARCHAR(255) NOT NULL,
    stored_path VARCHAR(700) NULL,
    archive_path VARCHAR(700) NULL,
    sha256 CHAR(64) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(40) NOT NULL DEFAULT 'processing',
    header_json LONGTEXT NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    eligible_rows INT UNSIGNED NOT NULL DEFAULT 0,
    unique_uid_count INT UNSIGNED NOT NULL DEFAULT 0,
    companies_created INT UNSIGNED NOT NULL DEFAULT 0,
    companies_updated INT UNSIGNED NOT NULL DEFAULT 0,
    companies_existing INT UNSIGNED NOT NULL DEFAULT 0,
    project_addresses_created INT UNSIGNED NOT NULL DEFAULT 0,
    mappings_created INT UNSIGNED NOT NULL DEFAULT 0,
    mappings_updated INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_no_uid INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_not_customer INT UNSIGNED NOT NULL DEFAULT 0,
    skipped_inactive INT UNSIGNED NOT NULL DEFAULT 0,
    invalid_uid_rows INT UNSIGNED NOT NULL DEFAULT 0,
    vies_unavailable_rows INT UNSIGNED NOT NULL DEFAULT 0,
    warning_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_rows INT UNSIGNED NOT NULL DEFAULT 0,
    error_reference VARCHAR(80) NULL,
    error_message TEXT NULL,
    report_mail_status VARCHAR(30) NOT NULL DEFAULT 'not_configured',
    report_mail_recipients TEXT NULL,
    report_mail_sent_at DATETIME NULL,
    report_mail_error TEXT NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    INDEX idx_sn_company_import_sha (sha256),
    INDEX idx_sn_company_import_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bestehende Teilstände ohne #1060-Hinweise reparieren.
-- CREATE TABLE enthält die Spalten bereits für Neuinstallationen. Die folgenden
-- Prüfungen führen ALTER TABLE nur aus, wenn eine Spalte tatsächlich fehlt.
SET @wz_schema := DATABASE();

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'shippingnet_company_import_files'
          AND COLUMN_NAME = 'report_mail_status'
    ),
    'SELECT 1',
    'ALTER TABLE `shippingnet_company_import_files` ADD COLUMN `report_mail_status` VARCHAR(30) NOT NULL DEFAULT ''not_configured'' AFTER `error_message`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'shippingnet_company_import_files'
          AND COLUMN_NAME = 'report_mail_recipients'
    ),
    'SELECT 1',
    'ALTER TABLE `shippingnet_company_import_files` ADD COLUMN `report_mail_recipients` TEXT NULL AFTER `report_mail_status`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'shippingnet_company_import_files'
          AND COLUMN_NAME = 'report_mail_sent_at'
    ),
    'SELECT 1',
    'ALTER TABLE `shippingnet_company_import_files` ADD COLUMN `report_mail_sent_at` DATETIME NULL AFTER `report_mail_recipients`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'shippingnet_company_import_files'
          AND COLUMN_NAME = 'report_mail_error'
    ),
    'SELECT 1',
    'ALTER TABLE `shippingnet_company_import_files` ADD COLUMN `report_mail_error` TEXT NULL AFTER `report_mail_sent_at`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

CREATE TABLE IF NOT EXISTS shippingnet_company_import_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_file_id BIGINT UNSIGNED NOT NULL,
    source_row_number INT UNSIGNED NOT NULL,
    orgunit_id VARCHAR(100) NULL,
    business_partner_number VARCHAR(100) NULL,
    uid_input VARCHAR(64) NULL,
    uid_normalized VARCHAR(64) NULL,
    source_name VARCHAR(500) NULL,
    action_code VARCHAR(80) NOT NULL,
    row_status VARCHAR(30) NOT NULL,
    vies_status VARCHAR(40) NULL,
    vies_message VARCHAR(500) NULL,
    customer_id INT UNSIGNED NULL,
    customer_address_id INT UNSIGNED NULL,
    message VARCHAR(1000) NULL,
    source_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_sn_company_import_rows_file (import_file_id, source_row_number),
    INDEX idx_sn_company_import_rows_uid (uid_normalized),
    INDEX idx_sn_company_import_rows_customer (customer_id, customer_address_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'customer_vat_checks'
          AND COLUMN_NAME = 'check_source'
    ),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD COLUMN `check_source` VARCHAR(40) NULL AFTER `raw_json`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'customer_vat_checks'
          AND COLUMN_NAME = 'source_import_id'
    ),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD COLUMN `source_import_id` BIGINT UNSIGNED NULL AFTER `check_source`'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

SET @wz_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = @wz_schema
          AND TABLE_NAME = 'customer_vat_checks'
          AND INDEX_NAME = 'idx_customer_vat_checks_import'
    ),
    'SELECT 1',
    'ALTER TABLE `customer_vat_checks` ADD INDEX `idx_customer_vat_checks_import` (`check_source`, `source_import_id`)'
);
PREPARE wz_stmt FROM @wz_sql;
EXECUTE wz_stmt;
DEALLOCATE PREPARE wz_stmt;

-- Shipping.net-Umsatzprofil für die vorliegende Shipments.csv.
-- BusinessPartnerNumber ist der eindeutige SN-Umsatzschlüssel.
-- CustomerID bleibt als informative OrgUnit-/Adressreferenz gespeichert.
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
    '{"required_headers":["KEY","BusinessPartnerNumber","CustomerID","Team","YearMonth","SalesTotal","CostTotal","ContributionMargin","ContributionMarginPercent"],"any_headers":["UpdateDateTime"],"priority":300,"max_error_ratio":0.01}',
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


UPDATE revenue_import_profiles SET is_active=0, updated_at=NOW() WHERE name='Shipping.net Shipments (Header-CSV)' AND version_no=1;

-- Automatischer Mailversand der Importberichte.
-- Die Empfänger werden in den Einstellungen über Benutzer-IDs und optionale Zusatzadressen gepflegt.
INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES
('shippingnet_company_import_report_enabled','0','bool','Shipping.net-Firmenimport: Bericht per E-Mail','Versendet nach jedem tatsächlich ausgeführten OrgUnits-Import automatisch einen Zusammenfassungsbericht mit CSV-Anhang.',1,NOW(),NOW()),
('shippingnet_company_import_report_user_ids','[]','json','Shipping.net-Firmenimport: Berichtsempfänger','Benutzer-IDs der internen Empfänger für automatische Firmenimportberichte.',1,NOW(),NOW()),
('shippingnet_company_import_report_extra_emails','','text','Shipping.net-Firmenimport: zusätzliche Empfänger','Zusätzliche externe oder funktionsbezogene E-Mail-Adressen für automatische Firmenimportberichte.',1,NOW(),NOW()),
('shippingnet_company_import_report_subject','Shipping.net-Firmenimport {status}: {file}','text','Shipping.net-Firmenimport: Betreff','Betreff des automatischen Importberichts. Platzhalter: {status}, {file}, {import.id}, {errors}, {warnings}.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE
    label=VALUES(label),description=VALUES(description),is_active=1,updated_at=NOW();
