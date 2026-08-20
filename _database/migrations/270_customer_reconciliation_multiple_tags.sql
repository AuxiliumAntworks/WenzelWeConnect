-- Mehrere zentral gepflegte Tags je Excel-Abgleich.

CREATE TABLE IF NOT EXISTS customer_reconciliation_import_tags (
    import_id BIGINT UNSIGNED NOT NULL,
    tag_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (import_id, tag_id),
    KEY idx_customer_reconciliation_import_tags_tag (tag_id, import_id),
    CONSTRAINT fk_customer_reconciliation_import_tags_import FOREIGN KEY (import_id) REFERENCES customer_reconciliation_imports(id) ON DELETE CASCADE,
    CONSTRAINT fk_customer_reconciliation_import_tags_tag FOREIGN KEY (tag_id) REFERENCES customer_tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO customer_reconciliation_import_tags (import_id, tag_id, created_at)
SELECT id, tag_id, COALESCE(analyzed_at, created_at)
FROM customer_reconciliation_imports
WHERE tag_id IS NOT NULL;
