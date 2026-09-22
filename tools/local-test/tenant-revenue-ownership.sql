ALTER TABLE revenue_facts
 ADD tenant_id INT UNSIGNED NULL,
 ADD KEY idx_revenue_tenant_customer_period(tenant_id,customer_id,period_month),
 ADD CONSTRAINT fk_revenue_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 ADD CONSTRAINT fk_revenue_tenant_customer FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id) ON DELETE RESTRICT ON UPDATE RESTRICT;
UPDATE revenue_facts rf JOIN customers c ON c.id=rf.customer_id
 JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel'
 SET rf.tenant_id=t.id WHERE rf.tenant_id IS NULL;
