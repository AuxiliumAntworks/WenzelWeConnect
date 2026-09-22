ALTER TABLE leads
 ADD tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_leads_tenant_id(tenant_id,id),
 ADD CONSTRAINT fk_lead_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 ADD CONSTRAINT fk_lead_tenant_customer FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id) ON DELETE RESTRICT ON UPDATE RESTRICT;
UPDATE leads l JOIN customers c ON c.id=l.customer_id
 JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel'
 SET l.tenant_id=t.id WHERE l.tenant_id IS NULL;
