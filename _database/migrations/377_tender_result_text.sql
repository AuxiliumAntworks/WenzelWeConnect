CREATE TABLE IF NOT EXISTS tenant_tender_result_texts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 body LONGTEXT NOT NULL,
 resolved_body LONGTEXT NOT NULL,
 content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY uq_tender_result_text_request (tenant_id,actor_id,request_key),
 KEY ix_tender_result_text_current (tenant_id,tender_id,id),
 CONSTRAINT fk_result_text_tender FOREIGN KEY (tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 CONSTRAINT fk_result_text_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
