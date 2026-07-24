ALTER TABLE customer_documents
    ADD COLUMN IF NOT EXISTS document_date DATE NULL AFTER body_html;

UPDATE customer_documents
SET document_date = DATE(created_at)
WHERE document_type = 'letter'
  AND document_date IS NULL;
