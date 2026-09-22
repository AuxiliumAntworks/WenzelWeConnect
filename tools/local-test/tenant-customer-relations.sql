CREATE TABLE customer_tenant_relations (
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
INSERT INTO customer_tenant_relations(tenant_id,customer_id,status,customer_type,payment_terms_days,invoice_cycle,responsible_user_id,default_processor_contact_id,default_sales_contact_id,internal_note,cas_notes,general_info,financial_data,financial_data_source,financial_data_updated_at,created_by,updated_by,created_at,updated_at)
 SELECT t.id,c.id,c.status,c.customer_type,c.payment_terms_days,c.invoice_cycle,c.responsible_user_id,c.default_processor_contact_id,c.default_sales_contact_id,c.internal_note,c.cas_notes,c.general_info,c.financial_data,c.financial_data_source,c.financial_data_updated_at,c.created_by,c.updated_by,COALESCE(c.created_at,NOW()),COALESCE(c.updated_at,NOW())
 FROM customers c JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel';
CREATE TABLE customer_tenant_discount_tiers (
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 sort_order SMALLINT UNSIGNED NOT NULL,
 days INT UNSIGNED NOT NULL,
 discount_percent DECIMAL(5,2) NOT NULL,
 PRIMARY KEY(tenant_id,customer_id,sort_order),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT INTO customer_tenant_discount_tiers SELECT r.tenant_id,d.customer_id,d.sort_order,d.days,d.discount_percent FROM customer_payment_discount_tiers d JOIN customer_tenant_relations r ON r.customer_id=d.customer_id;
CREATE TABLE tenant_internal_contacts (
 tenant_id INT UNSIGNED NOT NULL,
 contact_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(tenant_id,contact_id),
 FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 FOREIGN KEY(contact_id) REFERENCES wenzel_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
INSERT INTO tenant_internal_contacts SELECT t.id,c.id FROM wenzel_contacts c CROSS JOIN app_tenants t WHERE t.code='wenzel';
CREATE TABLE customer_tenant_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 customer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 before_values LONGTEXT NULL,
 after_values LONGTEXT NOT NULL,
 occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE offers DROP FOREIGN KEY fk_offer_tenant_customer, ADD CONSTRAINT fk_offer_customer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE leads DROP FOREIGN KEY fk_lead_tenant_customer, ADD CONSTRAINT fk_lead_customer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE tenders DROP FOREIGN KEY fk_tender_tenant_customer, ADD CONSTRAINT fk_tender_customer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE customer_documents DROP FOREIGN KEY fk_document_tenant_customer, ADD CONSTRAINT fk_document_customer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE revenue_facts DROP FOREIGN KEY fk_revenue_tenant_customer, ADD CONSTRAINT fk_revenue_customer_relation FOREIGN KEY(tenant_id,customer_id) REFERENCES customer_tenant_relations(tenant_id,customer_id) ON DELETE RESTRICT ON UPDATE RESTRICT;
