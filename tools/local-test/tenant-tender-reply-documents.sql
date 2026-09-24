CREATE TABLE tenant_tender_reply_documents (
 message_id BIGINT UNSIGNED NOT NULL,
 document_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 request_id BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 PRIMARY KEY(message_id,document_id),
 FOREIGN KEY(message_id) REFERENCES tender_price_request_messages(id) ON DELETE RESTRICT,
 FOREIGN KEY(document_id) REFERENCES tender_documents(id) ON DELETE RESTRICT,
 FOREIGN KEY(request_id) REFERENCES tender_price_requests(id) ON DELETE RESTRICT,
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
