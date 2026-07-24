ALTER TABLE customer_documents
    ADD COLUMN IF NOT EXISTS offer_id INT UNSIGNED NULL AFTER customer_contact_id,
    ADD INDEX IF NOT EXISTS idx_customer_documents_offer (offer_id);

SET @customer_document_db := DATABASE();
SET @customer_document_offer_fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE CONSTRAINT_SCHEMA = @customer_document_db
      AND TABLE_NAME = 'customer_documents'
      AND COLUMN_NAME = 'offer_id'
      AND REFERENCED_TABLE_NAME = 'offers'
      AND REFERENCED_COLUMN_NAME = 'id'
);
SET @customer_document_offer_fk_sql := IF(
    @customer_document_offer_fk_exists = 0,
    'ALTER TABLE customer_documents ADD CONSTRAINT fk_customer_documents_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE SET NULL',
    'SELECT 1'
);
PREPARE customer_document_offer_fk_stmt FROM @customer_document_offer_fk_sql;
EXECUTE customer_document_offer_fk_stmt;
DEALLOCATE PREPARE customer_document_offer_fk_stmt;
