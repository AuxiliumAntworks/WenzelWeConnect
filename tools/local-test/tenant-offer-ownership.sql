-- Local-only pilot. NULL remains deliberately inaccessible to the tenant reader.
ALTER TABLE customers
 ADD COLUMN tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_customers_tenant_id (tenant_id,id),
 ADD CONSTRAINT fk_customer_app_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT;
ALTER TABLE offers
 ADD COLUMN tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_offers_tenant_id (tenant_id,id),
 ADD CONSTRAINT fk_offer_app_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 ADD CONSTRAINT fk_offer_tenant_customer FOREIGN KEY (tenant_id,customer_id) REFERENCES customers(tenant_id,id) ON DELETE RESTRICT ON UPDATE RESTRICT;
