ALTER TABLE customer_documents
    ADD COLUMN IF NOT EXISTS approval_mode ENUM('all','any') NOT NULL DEFAULT 'all' AFTER status;

ALTER TABLE customer_document_approvals
    MODIFY COLUMN status ENUM('pending','approved','rejected','not_required') NOT NULL DEFAULT 'pending';
