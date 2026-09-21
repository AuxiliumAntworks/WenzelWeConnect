CREATE TABLE tenant_offer_comments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 body TEXT NOT NULL,
 request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(tenant_id,created_by,request_key),
 UNIQUE KEY(tenant_id,id),
 INDEX(tenant_id,offer_id,created_at,id),
 FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_comment_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 comment_id BIGINT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 UNIQUE KEY(tenant_id,comment_id),
 FOREIGN KEY(tenant_id,comment_id) REFERENCES tenant_offer_comments(tenant_id,id) ON DELETE RESTRICT,
 FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
