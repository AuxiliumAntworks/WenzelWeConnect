-- Wartbare Kategorien für zentral gespeicherte Newsletter-Anhänge.

CREATE TABLE IF NOT EXISTS newsletter_attachment_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_system TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    archived_at DATETIME NULL,
    archived_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_newsletter_attachment_category_name (name),
    KEY idx_newsletter_attachment_category_active (is_active, sort_order, name),
    CONSTRAINT fk_newsletter_attachment_category_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_attachment_category_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_newsletter_attachment_category_archived_by FOREIGN KEY (archived_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO newsletter_attachment_categories (name,sort_order,is_active,is_system,created_at,updated_at)
SELECT 'Allgemein',100,1,1,NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM newsletter_attachment_categories WHERE name='Allgemein');

ALTER TABLE newsletter_global_attachments
    ADD COLUMN IF NOT EXISTS category_id BIGINT UNSIGNED NULL AFTER id;

UPDATE newsletter_global_attachments attachment
JOIN newsletter_attachment_categories category ON category.name='Allgemein'
SET attachment.category_id=category.id
WHERE attachment.category_id IS NULL;

ALTER TABLE newsletter_global_attachments
    MODIFY COLUMN category_id BIGINT UNSIGNED NOT NULL,
    ADD KEY idx_newsletter_global_attachment_category (category_id, archived_at),
    ADD CONSTRAINT fk_newsletter_global_attachment_category FOREIGN KEY (category_id) REFERENCES newsletter_attachment_categories(id) ON DELETE RESTRICT;
