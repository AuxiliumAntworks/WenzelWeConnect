-- Existing configurable offer structure belongs to Wenzel; no implicit cross-tenant grants.
INSERT INTO tenant_offer_resources(resource_kind,resource_id,owner_tenant_id)
SELECT 'structure_rule',r.id,t.id FROM offer_structure_rules r JOIN app_tenants t ON t.code='wenzel';
