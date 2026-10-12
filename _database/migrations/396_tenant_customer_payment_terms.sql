-- Additive payment-only rollout; no adoption or operational foreign-key changes.
CREATE TABLE IF NOT EXISTS customer_tenant_relations (
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 status VARCHAR(20) NULL,
 customer_type VARCHAR(20) NULL,
 payment_terms_days INT UNSIGNED NULL,
 invoice_cycle VARCHAR(120) NULL,
 responsible_user_id INT UNSIGNED NULL,
 default_processor_contact_id INT UNSIGNED NULL,
 default_sales_contact_id INT UNSIGNED NULL,
 internal_note TEXT NULL,
 cas_notes TEXT NULL,
 general_info TEXT NULL,
 financial_data TEXT NULL,
 financial_data_source VARCHAR(120) NULL,
 financial_data_updated_at DATETIME NULL,
 potential_amount DECIMAL(18,2) NULL,
 potential_currency CHAR(3) NULL,
 potential_period VARCHAR(40) NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL,
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,customer_id),
 KEY(tenant_id,status,customer_id),
 KEY(tenant_id,default_sales_contact_id,customer_id),
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_tenant_discount_tiers (
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 sort_order SMALLINT UNSIGNED NOT NULL,
 days INT UNSIGNED NOT NULL,
 discount_percent DECIMAL(5,2) NOT NULL,
 PRIMARY KEY(tenant_id,customer_id,sort_order),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_tenant_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_values LONGTEXT NULL,
 after_values LONGTEXT NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tenant_customer_payment_rollout (
 id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
 enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
 activated_by INT UNSIGNED NULL,
 activated_at DATETIME(6) NULL
) ENGINE=InnoDB;
INSERT IGNORE INTO tenant_customer_payment_rollout(id,enabled) VALUES(1,0);
CREATE TABLE IF NOT EXISTS tenant_customer_payment_adoption (
 customer_id INT UNSIGNED NOT NULL PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 adopted_hash CHAR(64) NOT NULL,
 adopted_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
