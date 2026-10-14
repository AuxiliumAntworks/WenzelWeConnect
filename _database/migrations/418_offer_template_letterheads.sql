-- Additive, repeatable. No existing offers, templates or PDFs are rewritten.
SET SESSION lock_wait_timeout = 5;
CREATE TABLE IF NOT EXISTS offer_template_letterheads (
 tenant_id INT UNSIGNED NOT NULL,
 template_id INT UNSIGNED NOT NULL,
 pdf_bytes LONGBLOB NULL,
 first_pdf_bytes LONGBLOB NULL,
 following_pdf_bytes LONGBLOB NULL,
 first_filename VARCHAR(255) NULL,
 following_filename VARCHAR(255) NULL,
 sha256 CHAR(64) NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tenant_id, template_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
