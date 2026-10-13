-- Additive Kundenablage; keine Umdeutung oder Migration vorhandener Dokumente.
CREATE TABLE IF NOT EXISTS customer_tender_originals (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 original_name VARCHAR(255) NOT NULL,
 storage_key CHAR(48) NOT NULL,
 mime_type VARCHAR(150) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_customer_original_storage(storage_key),
 UNIQUE KEY uq_customer_original_context(tenant_id,customer_id,id),
 CONSTRAINT fk_customer_original_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_customer_original_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
 CONSTRAINT fk_customer_original_actor FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS customer_tender_original_years (
 document_id BIGINT UNSIGNED NOT NULL,
 usage_year SMALLINT UNSIGNED NOT NULL,
 PRIMARY KEY(document_id,usage_year),
 CONSTRAINT fk_customer_original_year FOREIGN KEY(document_id) REFERENCES customer_tender_originals(id),
 CONSTRAINT ck_customer_original_year CHECK(usage_year BETWEEN 1000 AND 9999)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS customer_tender_original_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 event_type VARCHAR(40) NOT NULL,
 request_key CHAR(32) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 details_json LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_customer_original_request(tenant_id,actor_id,request_key),
 KEY idx_customer_original_events(tenant_id,customer_id,id),
 CONSTRAINT fk_customer_original_event_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_customer_original_event_customer FOREIGN KEY(customer_id) REFERENCES customers(id),
 CONSTRAINT fk_customer_original_event_actor FOREIGN KEY(actor_id) REFERENCES users(id),
 CONSTRAINT ck_customer_original_event_json CHECK(JSON_VALID(details_json))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
