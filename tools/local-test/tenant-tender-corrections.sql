ALTER TABLE tenant_tender_submissions
 ADD KEY idx_tender_submission_parent (tenant_id,tender_id),
 ADD KEY idx_tender_submission_approval (approval_id),
 DROP INDEX tenant_id,
 DROP INDEX approval_id;
ALTER TABLE tenant_tender_results
 ADD KEY idx_tender_result_parent (tenant_id,tender_id),
 ADD KEY idx_tender_result_submission (submission_id),
 DROP INDEX tenant_id,
 DROP INDEX submission_id;
CREATE TABLE tenant_tender_submission_withdrawals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 submission_id BIGINT UNSIGNED NOT NULL,
 withdrawn_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reason VARCHAR(1000) NOT NULL,
 withdrawn_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(submission_id),
 UNIQUE KEY(tenant_id,withdrawn_by,request_key),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(submission_id) REFERENCES tenant_tender_submissions(id) ON DELETE RESTRICT,
 FOREIGN KEY(withdrawn_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_tender_result_withdrawals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 tender_id BIGINT UNSIGNED NOT NULL,
 result_id BIGINT UNSIGNED NOT NULL,
 withdrawn_by INT UNSIGNED NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 reason VARCHAR(1000) NOT NULL,
 withdrawn_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(result_id),
 UNIQUE KEY(tenant_id,withdrawn_by,request_key),
 FOREIGN KEY(tenant_id,tender_id) REFERENCES tenders(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(result_id) REFERENCES tenant_tender_results(id) ON DELETE RESTRICT,
 FOREIGN KEY(withdrawn_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.submission.correction',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.submission.correction');
INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled)
 SELECT id,'tenders.result.correction',1 FROM app_tenants WHERE NOT EXISTS(SELECT 1 FROM tenant_permission_scopes s WHERE s.tenant_id=app_tenants.id AND s.scope_code='tenders.result.correction');
