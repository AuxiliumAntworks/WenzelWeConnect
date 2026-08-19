-- Zentral gepflegte Unternehmens-Tags und nachvollziehbare Excel-Abgleiche.

CREATE TABLE IF NOT EXISTS customer_tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    normalized_name VARCHAR(140) NOT NULL,
    description TEXT NULL,
    color CHAR(7) NOT NULL DEFAULT '#82BC21',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_tags_normalized_name (normalized_name),
    KEY idx_customer_tags_active_sort (is_active, sort_order, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_reconciliation_imports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_token CHAR(32) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    source_path VARCHAR(700) NOT NULL,
    output_path VARCHAR(700) NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256 CHAR(64) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'uploaded',
    header_row INT UNSIGNED NULL,
    mapping_json LONGTEXT NULL,
    summary_json LONGTEXT NULL,
    tag_id INT UNSIGNED NULL,
    total_rows INT UNSIGNED NOT NULL DEFAULT 0,
    matched_rows INT UNSIGNED NOT NULL DEFAULT 0,
    review_rows INT UNSIGNED NOT NULL DEFAULT 0,
    ambiguous_rows INT UNSIGNED NOT NULL DEFAULT 0,
    unmatched_rows INT UNSIGNED NOT NULL DEFAULT 0,
    tagged_rows INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_by INT UNSIGNED NULL,
    applied_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    analyzed_at DATETIME NULL,
    applied_at DATETIME NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_reconciliation_token (import_token),
    KEY idx_customer_reconciliation_status (status, created_at),
    KEY idx_customer_reconciliation_user (uploaded_by, created_at),
    CONSTRAINT fk_customer_reconciliation_tag FOREIGN KEY (tag_id) REFERENCES customer_tags(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_reconciliation_rows (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    import_id BIGINT UNSIGNED NOT NULL,
    source_row_number INT UNSIGNED NOT NULL,
    source_name VARCHAR(500) NULL,
    source_customer_number VARCHAR(100) NULL,
    source_uid VARCHAR(100) NULL,
    source_zip VARCHAR(40) NULL,
    source_city VARCHAR(190) NULL,
    source_country VARCHAR(80) NULL,
    source_website VARCHAR(500) NULL,
    source_email VARCHAR(320) NULL,
    normalized_name VARCHAR(500) NULL,
    match_status VARCHAR(30) NOT NULL DEFAULT 'unmatched',
    match_score INT UNSIGNED NOT NULL DEFAULT 0,
    match_method VARCHAR(255) NULL,
    customer_id INT UNSIGNED NULL,
    candidates_json LONGTEXT NULL,
    raw_json LONGTEXT NULL,
    tag_applied TINYINT(1) NOT NULL DEFAULT 0,
    decision_by INT UNSIGNED NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_customer_reconciliation_row (import_id, source_row_number),
    KEY idx_customer_reconciliation_rows_status (import_id, match_status),
    KEY idx_customer_reconciliation_rows_customer (customer_id),
    CONSTRAINT fk_customer_reconciliation_rows_import FOREIGN KEY (import_id) REFERENCES customer_reconciliation_imports(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_reconciliation_rows_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_tag_assignments (
    customer_id INT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    source VARCHAR(30) NOT NULL DEFAULT 'manual',
    import_id BIGINT UNSIGNED NULL,
    assigned_by INT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL,
    PRIMARY KEY (customer_id, tag_id),
    KEY idx_customer_tag_assignments_tag (tag_id, customer_id),
    KEY idx_customer_tag_assignments_import (import_id),
    CONSTRAINT fk_customer_tag_assignments_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_tag_assignments_tag FOREIGN KEY (tag_id) REFERENCES customer_tags(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_tag_assignments_import FOREIGN KEY (import_id) REFERENCES customer_reconciliation_imports(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code,name,description,category,created_at,updated_at) VALUES
    ('customer_reconciliation.view', 'Datenabgleich ansehen', 'Excel-Abgleiche mit dem WeConnect-Kundenbestand ansehen und herunterladen.', 'customers', NOW(), NOW()),
    ('customer_reconciliation.run', 'Datenabgleich ausführen', 'Excel-Dateien hochladen, analysieren und bestätigte Treffer mit Tags versehen.', 'customers', NOW(), NOW()),
    ('customer_tags.manage', 'Unternehmens-Tags verwalten', 'Zentrale Unternehmens-Tags anlegen, bearbeiten und deaktivieren.', 'customers', NOW(), NOW())
ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),category=VALUES(category),updated_at=NOW();

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id
FROM roles r
JOIN permissions p ON p.code IN ('customer_reconciliation.view','customer_reconciliation.run','customer_tags.manage')
WHERE r.code IN ('admin','superadmin','sysadmin');
