-- Local-only ownership registry. Existing commercial resources belong to Wenzel.
CREATE TABLE tenant_offer_resources (
 resource_kind VARCHAR(40) NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 owner_tenant_id INT UNSIGNED NOT NULL,
 PRIMARY KEY(resource_kind,resource_id),
 CONSTRAINT fk_offer_resource_owner FOREIGN KEY(owner_tenant_id) REFERENCES app_tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_resource_grants (
 resource_kind VARCHAR(40) NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(resource_kind,resource_id,tenant_id),
 CONSTRAINT fk_offer_resource_grant_resource FOREIGN KEY(resource_kind,resource_id) REFERENCES tenant_offer_resources(resource_kind,resource_id),
 CONSTRAINT fk_offer_resource_grant_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_offer_resource_grant_actor FOREIGN KEY(created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE tenant_offer_workflow_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 offer_id INT UNSIGNED NOT NULL,
 actor_id INT UNSIGNED NOT NULL,
 action_code VARCHAR(60) NOT NULL,
 request_key CHAR(32) NOT NULL,
 before_values LONGTEXT NULL,
 after_values LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_offer_workflow_request(tenant_id,request_key),
 CONSTRAINT fk_offer_workflow_tenant FOREIGN KEY(tenant_id) REFERENCES app_tenants(id),
 CONSTRAINT fk_offer_workflow_offer FOREIGN KEY(tenant_id,offer_id) REFERENCES offers(tenant_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'company',r.id,t.id FROM offer_companies r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'template',r.id,t.id FROM offer_templates r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'block',r.id,t.id FROM offer_blocks r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'block_template',r.id,t.id FROM offer_block_template_sets r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'text_template',r.id,t.id FROM offer_text_templates r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'tariff',r.id,t.id FROM freight_tariff_sets r JOIN app_tenants t ON t.code='wenzel';

INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id) SELECT 'zone_model',r.id,t.id FROM freight_zone_models r JOIN app_tenants t ON t.code='wenzel';
