ALTER TABLE customer_documents
 ADD tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_customer_documents_tenant_id(tenant_id,id),
 ADD CONSTRAINT fk_document_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 ADD CONSTRAINT fk_document_tenant_customer FOREIGN KEY(tenant_id,customer_id) REFERENCES customers(tenant_id,id) ON DELETE RESTRICT ON UPDATE RESTRICT;
ALTER TABLE customer_address_maps
 ADD tenant_id INT UNSIGNED NULL,
 ADD UNIQUE KEY uq_customer_maps_tenant_id(tenant_id,id),
 ADD CONSTRAINT fk_customer_map_app_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT;
UPDATE customer_documents d JOIN customers c ON c.id=d.customer_id
 JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel'
 SET d.tenant_id=t.id WHERE d.tenant_id IS NULL;
UPDATE customer_address_maps d JOIN customers c ON c.id=d.customer_id
 JOIN app_tenants t ON t.id=c.tenant_id AND t.code='wenzel'
 SET d.tenant_id=t.id WHERE d.tenant_id IS NULL;
