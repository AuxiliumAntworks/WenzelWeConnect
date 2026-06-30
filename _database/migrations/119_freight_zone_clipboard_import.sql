-- v633: Flexibler Zwischenablage-Import für Zonenmodelle.
-- Mehrere Importdefinitionen erlauben unterschiedliche Excel-/Lieferantenstrukturen.

CREATE TABLE IF NOT EXISTS freight_zone_import_definitions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(190) NOT NULL,
    source_format ENUM('auto','ranges','postal_zone','zone_columns') NOT NULL DEFAULT 'auto',
    country_mode ENUM('auto','fixed') NOT NULL DEFAULT 'auto',
    fixed_country_code CHAR(2) NULL,
    postal_length TINYINT UNSIGNED NOT NULL DEFAULT 0,
    postal_pattern ENUM('auto','digits','NN-NNN') NOT NULL DEFAULT 'auto',
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    updated_by INT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_zone_import_definitions_active (is_active, sort_order, name),
    INDEX idx_zone_import_definitions_country (fixed_country_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS freight_zone_model_imports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    zone_model_id INT UNSIGNED NOT NULL,
    import_definition_id INT UNSIGNED NULL,
    import_mode ENUM('new','merge','replace') NOT NULL DEFAULT 'new',
    source_data LONGTEXT NOT NULL,
    normalized_data LONGTEXT NULL,
    row_count INT UNSIGNED NOT NULL DEFAULT 0,
    warning_count INT UNSIGNED NOT NULL DEFAULT 0,
    error_count INT UNSIGNED NOT NULL DEFAULT 0,
    imported_by INT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_zone_model_imports_model (zone_model_id, created_at),
    INDEX idx_zone_model_imports_definition (import_definition_id),
    CONSTRAINT fk_zone_model_imports_model FOREIGN KEY (zone_model_id) REFERENCES freight_zone_models(id) ON DELETE CASCADE,
    CONSTRAINT fk_zone_model_imports_definition FOREIGN KEY (import_definition_id) REFERENCES freight_zone_import_definitions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO freight_zone_import_definitions
(name, source_format, country_mode, fixed_country_code, postal_length, postal_pattern, sort_order, is_active, created_at, updated_at)
SELECT 'Standard – PLZ von / PLZ bis / Zone', 'ranges', 'auto', NULL, 0, 'auto', 10, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM freight_zone_import_definitions WHERE name='Standard – PLZ von / PLZ bis / Zone');

INSERT INTO freight_zone_import_definitions
(name, source_format, country_mode, fixed_country_code, postal_length, postal_pattern, sort_order, is_active, created_at, updated_at)
SELECT 'Standard – PLZ / Zone', 'postal_zone', 'auto', NULL, 0, 'auto', 20, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM freight_zone_import_definitions WHERE name='Standard – PLZ / Zone');

INSERT INTO freight_zone_import_definitions
(name, source_format, country_mode, fixed_country_code, postal_length, postal_pattern, sort_order, is_active, created_at, updated_at)
SELECT 'Standard – Zonen als Spalten', 'zone_columns', 'auto', NULL, 0, 'auto', 30, 1, NOW(), NOW()
WHERE NOT EXISTS (SELECT 1 FROM freight_zone_import_definitions WHERE name='Standard – Zonen als Spalten');
