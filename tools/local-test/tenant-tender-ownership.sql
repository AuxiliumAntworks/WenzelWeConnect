ALTER TABLE tenders
 ADD tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_tenders_tenant_id(tenant_id,id),
 ADD CONSTRAINT fk_tender_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 ADD CONSTRAINT fk_tender_tenant_customer FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id) ON DELETE RESTRICT ON UPDATE RESTRICT;
-- Only verified existing Wenzel/customer relationships; ambiguous rows remain unassigned.
UPDATE tenders td JOIN customers c ON c.id=td.customer_id
 JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel'
 SET td.tenant_id=t.id WHERE td.tenant_id IS NULL;
