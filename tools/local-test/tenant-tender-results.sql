CREATE TABLE tenant_tender_results (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 submission_id BIGINT UNSIGNED NOT NULL,
 recorded_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 outcome VARCHAR(4) NOT NULL CHECK(outcome IN ('won','lost')),
 external_reference VARCHAR(500) NOT NULL,
 reason VARCHAR(1000) NULL,
 note TEXT NULL,
 decided_at DATETIME NOT NULL,
 recorded_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(tenant_id,tender_id),
 UNIQUE KEY(submission_id),
 UNIQUE KEY(tenant_id,recorded_by,request_key),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(submission_id) REFERENCES tenant_tender_submissions(id) ON DELETE RESTRICT,
 FOREIGN KEY(recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.result',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.result');
