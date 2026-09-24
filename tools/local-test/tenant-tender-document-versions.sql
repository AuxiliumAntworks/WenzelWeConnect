CREATE TABLE tenant_tender_document_versions (
 document_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 previous_document_id BIGINT UNSIGNED NOT NULL,
 root_document_id BIGINT UNSIGNED NOT NULL,
 version_no INT UNSIGNED NOT NULL,
 UNIQUE KEY(previous_document_id),
 UNIQUE KEY(root_document_id,version_no),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(document_id) REFERENCES tender_documents(id) ON DELETE RESTRICT,
 FOREIGN KEY(previous_document_id) REFERENCES tender_documents(id) ON DELETE RESTRICT,
 FOREIGN KEY(root_document_id) REFERENCES tender_documents(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
