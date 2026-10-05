ALTER TABLE users ADD COLUMN IF NOT EXISTS tender_original_documents_required TINYINT(1) NOT NULL DEFAULT 1;
