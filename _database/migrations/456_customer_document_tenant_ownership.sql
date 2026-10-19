-- Additive schema only. No implicit ownership, rights or runtime activation.
-- NULL remains compatible with legacy writers until the separately accepted cutover.
SET @wc_document_previous_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE customer_documents
    ADD COLUMN IF NOT EXISTS tenant_id INT UNSIGNED NULL,
    ALGORITHM=INSTANT;
ALTER TABLE customer_documents
    ADD INDEX IF NOT EXISTS idx_customer_documents_tenant_customer (tenant_id,customer_id,id),
    ALGORITHM=INPLACE, LOCK=NONE;
SET SESSION lock_wait_timeout=@wc_document_previous_lock_wait;
