CREATE TABLE tenant_tender_archives (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 approval_id BIGINT UNSIGNED NOT NULL,
 submission_id BIGINT UNSIGNED NOT NULL,
 result_id BIGINT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 storage_path VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 file_name VARCHAR(255) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 manifest_json LONGTEXT NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(result_id),
 UNIQUE KEY(tenant_id,created_by,request_key),
 UNIQUE KEY(storage_path),
 KEY idx_tender_archive_parent(tenant_id,tender_id),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(approval_id) REFERENCES tenant_tender_approvals(id) ON DELETE RESTRICT,
 FOREIGN KEY(submission_id) REFERENCES tenant_tender_submissions(id) ON DELETE RESTRICT,
 FOREIGN KEY(result_id) REFERENCES tenant_tender_results(id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.archive',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.archive');
